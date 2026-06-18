<?php

namespace NotreveWhatsapp;

use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * Resolves the real WhatsApp number for a WHMCS client phone.
 *
 * It does not overwrite tblclients.phonenumber. It stores a module-level cache so
 * phone calls/SMS can keep using the official WHMCS number while WhatsApp sends
 * use the validated WhatsApp number.
 */
class PhoneResolverService
{
    public static function isEnabled(): bool
    {
        return SettingsService::get('phone_validation_enabled', '1') === '1';
    }

    /**
     * Returns the preferred source phone for a queue item.
     * When enabled, re-send/current sends use the current WHMCS phone instead of an old queue snapshot.
     */
    public static function sourcePhoneForQueueItem(object $item): string
    {
        $phone = (string)($item->phone ?? '');

        if (SettingsService::get('queue_use_current_phone_on_send', '1') !== '1') {
            return $phone;
        }

        $clientId = (int)($item->client_id ?? 0);
        if ($clientId <= 0) {
            return $phone;
        }

        try {
            $pref = Capsule::table('mod_notreve_whatsapp_client_preferences')
                ->where('client_id', $clientId)
                ->first();

            if ($pref && !(bool)$pref->whatsapp_enabled) {
                return '';
            }

            if ($pref && !empty($pref->phone_override)) {
                return (string)$pref->phone_override;
            }

            $current = Capsule::table('tblclients')
                ->where('id', $clientId)
                ->value('phonenumber');

            return $current ? (string)$current : $phone;
        } catch (\Throwable $e) {
            return $phone;
        }
    }

    /**
     * Resolve phone for sending. Returns an array with success, phone and metadata.
     */
    public static function resolveForSending(int $clientId, string $rawPhone, ApiClient $apiClient, bool $force = false, array $context = []): array
    {
        $countryCode = SettingsService::get('default_country_code', '55');
        $brFallback  = SettingsService::get('phone_br_ninth_digit_fallback', '1') === '1';
        $normalized  = PhoneHelper::normalize($rawPhone, $countryCode);

        if (!$normalized) {
            return [
                'success' => false,
                'phone' => null,
                'source' => 'invalid_format',
                'message' => 'Telefone inválido ou ausente.',
            ];
        }

        if (!self::isEnabled()) {
            return [
                'success' => true,
                'phone' => $normalized,
                'source' => 'validation_disabled',
                'message' => 'Validação desativada.',
            ];
        }

        // When enabled, every send/re-send calls /user/check instead of trusting
        // a previous cache entry. This is heavier, but it is safer while the base
        // has numbers with and without the Brazilian ninth digit.
        if (SettingsService::get('phone_validation_force_every_send', '1') === '1') {
            $force = true;
        }

        $cached = $force ? null : self::getCache($clientId, $normalized);
        if ($cached) {
            if ((int)$cached->is_valid === 1 && !empty($cached->whatsapp_phone)) {
                return [
                    'success' => true,
                    'phone' => (string)$cached->whatsapp_phone,
                    'source' => 'cache',
                    'jid' => $cached->jid ?? null,
                    'verified_name' => $cached->verified_name ?? null,
                    'rule_used' => $cached->rule_used ?? 'cache',
                    'message' => 'Telefone WhatsApp encontrado em cache.',
                ];
            }

            return [
                'success' => false,
                'phone' => null,
                'source' => 'cache_invalid',
                'message' => 'Nenhuma variação deste telefone foi encontrada no WhatsApp recentemente.',
            ];
        }

        $candidates = PhoneHelper::candidates($normalized, $countryCode, $brFallback);
        if (empty($candidates)) {
            return [
                'success' => false,
                'phone' => null,
                'source' => 'no_candidates',
                'message' => 'Não foi possível gerar candidatos de telefone.',
            ];
        }

        $result = $apiClient->checkUsers($candidates);
        if (empty($result['success'])) {
            $message = 'Falha ao validar telefone no WhatsApp: ' . ($result['error_message'] ?? 'erro desconhecido');
            self::logValidation($clientId, $normalized, null, $candidates, $result, 'failed', $message, $context);
            return [
                'success' => false,
                'phone' => null,
                'source' => 'api_error',
                'message' => $message,
                'raw' => $result['raw'] ?? [],
            ];
        }

        $users = self::extractUsers($result['raw'] ?? []);
        $validByQuery = [];
        $validByJidPhone = [];

        foreach ($users as $user) {
            $query = preg_replace('/\D+/', '', (string)($user['Query'] ?? ''));
            $jid   = (string)($user['JID'] ?? '');
            $jidPhone = self::phoneFromJid($jid);

            if ($query === '' && $jidPhone !== '') {
                $query = $jidPhone;
            }

            $isValid = !empty($user['IsInWhatsapp']);
            if (!$isValid) {
                continue;
            }

            if ($query !== '') {
                $validByQuery[$query] = $user;
            }
            if ($jidPhone !== '') {
                $validByJidPhone[$jidPhone] = $user;
            }
        }

        foreach ($candidates as $candidate) {
            $user = $validByQuery[$candidate] ?? $validByJidPhone[$candidate] ?? null;
            if ($user) {
                $jidPhone = self::phoneFromJid((string)($user['JID'] ?? ''));

                // Important for Brazil: /user/check can validate the query number but return
                // the canonical WhatsApp JID without the ninth digit. In that case, send to
                // the JID phone, not blindly to the queried phone.
                $sendPhone = $candidate;
                if ($jidPhone !== '' && in_array($jidPhone, $candidates, true)) {
                    $sendPhone = $jidPhone;
                }

                $rule = PhoneHelper::brazilNinthDigitRule($normalized, $sendPhone);
                if ($sendPhone !== $candidate) {
                    $rule = $rule === 'original' ? 'jid_canonical' : $rule . '_via_jid';
                }

                self::saveCache($clientId, $normalized, $sendPhone, true, $rule, $user['JID'] ?? null, $user['VerifiedName'] ?? null);
                self::logValidation($clientId, $normalized, $sendPhone, $candidates, $result, 'valid', 'Número WhatsApp validado antes do envio.', $context, $rule, $user);

                return [
                    'success' => true,
                    'phone' => $sendPhone,
                    'source' => 'api_check',
                    'jid' => $user['JID'] ?? null,
                    'verified_name' => $user['VerifiedName'] ?? null,
                    'rule_used' => $rule,
                    'message' => $sendPhone === $normalized
                        ? 'Telefone original existe no WhatsApp.'
                        : 'Telefone ajustado para WhatsApp usando variação brasileira/canônica do JID.',
                ];
            }
        }

        self::saveCache($clientId, $normalized, null, false, 'not_found', null, null);
        $message = 'Nenhum candidato existe no WhatsApp: ' . implode(', ', $candidates);
        self::logValidation($clientId, $normalized, null, $candidates, $result, 'invalid', $message, $context);
        return [
            'success' => false,
            'phone' => null,
            'source' => 'not_found',
            'message' => $message,
        ];
    }



    public static function invalidateClient(int $clientId): void
    {
        try {
            Capsule::table('mod_notreve_whatsapp_phone_cache')
                ->where('client_id', $clientId)
                ->delete();
        } catch (\Throwable $e) {
            try { LogService::debug('PhoneResolver invalidate error: ' . $e->getMessage()); } catch (\Throwable $ignored) {}
        }
    }

    /**
     * Returns the latest cached WhatsApp phone for display/debug.
     */
    public static function getLastCacheForClient(int $clientId): ?object
    {
        try {
            return Capsule::table('mod_notreve_whatsapp_phone_cache')
                ->where('client_id', $clientId)
                ->orderByDesc('checked_at')
                ->first() ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function getCache(int $clientId, string $normalizedOriginal): ?object
    {
        try {
            return Capsule::table('mod_notreve_whatsapp_phone_cache')
                ->where('client_id', $clientId)
                ->where('normalized_original', $normalizedOriginal)
                ->where('expires_at', '>', date('Y-m-d H:i:s'))
                ->orderByDesc('checked_at')
                ->first() ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function saveCache(int $clientId, string $normalizedOriginal, ?string $whatsappPhone, bool $isValid, string $rule, ?string $jid, $verifiedName): void
    {
        try {
            $now       = date('Y-m-d H:i:s');
            $days      = max(1, (int)SettingsService::get('phone_validation_cache_days', 30));
            $expiresAt = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
            $verifiedName = is_scalar($verifiedName) ? (string)$verifiedName : null;

            $row = [
                'client_id' => $clientId ?: null,
                'original_phone' => $normalizedOriginal,
                'normalized_original' => $normalizedOriginal,
                'whatsapp_phone' => $whatsappPhone,
                'jid' => $jid,
                'is_valid' => $isValid ? 1 : 0,
                'rule_used' => $rule,
                'verified_name' => $verifiedName,
                'checked_at' => $now,
                'expires_at' => $expiresAt,
                'updated_at' => $now,
            ];

            $exists = Capsule::table('mod_notreve_whatsapp_phone_cache')
                ->where('client_id', $clientId)
                ->where('normalized_original', $normalizedOriginal)
                ->exists();

            if ($exists) {
                Capsule::table('mod_notreve_whatsapp_phone_cache')
                    ->where('client_id', $clientId)
                    ->where('normalized_original', $normalizedOriginal)
                    ->update($row);
            } else {
                $row['created_at'] = $now;
                Capsule::table('mod_notreve_whatsapp_phone_cache')->insert($row);
            }
        } catch (\Throwable $e) {
            try { LogService::debug('PhoneResolver cache save error: ' . $e->getMessage()); } catch (\Throwable $ignored) {}
        }
    }

    private static function phoneFromJid(string $jid): string
    {
        if ($jid === '') {
            return '';
        }

        $left = explode('@', $jid)[0] ?? '';
        $left = explode(':', $left)[0] ?? $left;
        return preg_replace('/\D+/', '', (string)$left);
    }

    private static function logValidation(int $clientId, string $originalPhone, ?string $resolvedPhone, array $candidates, array $apiResult, string $status, string $message, array $context = [], ?string $rule = null, ?array $matchedUser = null): void
    {
        try {
            $payload = [
                'original_phone' => $originalPhone,
                'resolved_phone' => $resolvedPhone,
                'candidates' => $candidates,
                'rule_used' => $rule,
                'matched_user' => $matchedUser,
                'api_raw' => $apiResult['raw'] ?? [],
                'api_error' => $apiResult['error_message'] ?? null,
            ];

            LogService::log([
                'queue_id' => $context['queue_id'] ?? null,
                'event_name' => 'phone_validation',
                'client_id' => $clientId ?: null,
                'client_name' => $context['client_name'] ?? null,
                'instance_id' => $context['instance_id'] ?? null,
                'phone' => $resolvedPhone ?: $originalPhone,
                'message_type' => 'system',
                'message' => 'Validação /user/check antes do envio. Candidatos: ' . implode(', ', $candidates),
                'status' => $status,
                'http_code' => $apiResult['http_code'] ?? null,
                'response_body' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'error_message' => $status === 'valid' ? null : $message,
                'created_at' => date('Y-m-d H:i:s'),
                'sent_at' => null,
            ]);
        } catch (\Throwable $e) {
            try { LogService::debug('PhoneResolver validation log error: ' . $e->getMessage()); } catch (\Throwable $ignored) {}
        }
    }

    private static function extractUsers(array $raw): array
    {
        $users = $raw['data']['Users'] ?? $raw['Users'] ?? [];

        if (!is_array($users)) {
            return [];
        }

        // Normal /user/check shape: [{IsInWhatsapp, JID, Query, VerifiedName}, ...]
        $isList = array_keys($users) === range(0, count($users) - 1);
        if ($isList) {
            return array_values(array_filter($users, 'is_array'));
        }

        // Defensive fallback for object keyed by JID.
        $out = [];
        foreach ($users as $jid => $info) {
            if (!is_array($info)) {
                continue;
            }
            $query = preg_replace('/\D+/', '', explode('@', (string)$jid)[0]);
            $out[] = [
                'IsInWhatsapp' => !empty($info['Devices']) || !empty($info['VerifiedName']) || !empty($info['Status']) || !empty($info['PictureID']),
                'JID' => (string)$jid,
                'Query' => $query,
                'VerifiedName' => $info['VerifiedName'] ?? '',
            ];
        }

        return $out;
    }
}
