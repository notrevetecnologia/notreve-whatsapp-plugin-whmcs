<?php

namespace NotreveWhatsapp;

use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * PhoneVerificationService — valida que o número WhatsApp do cliente pertence a ele.
 *
 * Fluxo:
 *  1. Admin clica "Verificar número" no perfil do cliente (ou troca automática ao editar).
 *  2. Geramos um código de 6 dígitos + token único e salvamos no banco (15 min de validade).
 *  3. Enfileiramos mensagem WhatsApp com código + link de verificação.
 *  4a. Cliente clica no link → hook ClientAreaPage intercepta → marca como verificado.
 *  4b. Ou admin informa o código manualmente na tela do cliente.
 *  5. Status "Verificado" aparece no widget admin do cliente.
 *
 * Regras de segurança:
 *  - Código expira em 15 minutos.
 *  - Máximo 3 tentativas por código (brute force protection).
 *  - Verificação é invalidada se o telefone do cliente mudar.
 */
class PhoneVerificationService
{
    private const CODE_TTL_MINUTES   = 15;
    private const MAX_ATTEMPTS       = 3;

    /**
     * Envia um código de verificação para o WhatsApp do cliente.
     * Retorna true se a mensagem foi enfileirada com sucesso.
     */
    public static function sendCode(int $clientId): bool
    {
        if (!SettingsService::isEnabled()) {
            return false;
        }

        $template = Capsule::table('mod_notreve_whatsapp_templates')
            ->where('event_name', 'phone_verification')
            ->where('enabled', 1)
            ->first();

        if (!$template) {
            return false;
        }

        $client = Capsule::table('tblclients')
            ->where('id', $clientId)
            ->first(['phonenumber', 'firstname', 'lastname', 'companyname']);

        if (!$client || empty($client->phonenumber)) {
            return false;
        }

        $cc    = SettingsService::get('default_country_code', '55');
        $phone = PhoneHelper::normalize($client->phonenumber, $cc);
        if (!$phone) {
            return false;
        }

        // Gera código e token
        $code      = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $verToken  = bin2hex(random_bytes(24)); // 48-char token para link
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . self::CODE_TTL_MINUTES . ' minutes'));
        $now       = date('Y-m-d H:i:s');

        // Substitui qualquer registro anterior (mantém apenas o mais recente)
        Capsule::table('mod_notreve_whatsapp_verifications')
            ->where('client_id', $clientId)
            ->delete();

        Capsule::table('mod_notreve_whatsapp_verifications')->insert([
            'client_id'  => $clientId,
            'phone'      => $phone,
            'code'       => $code,
            'token'      => $verToken,
            'verified'   => 0,
            'attempts'   => 0,
            'expires_at' => $expiresAt,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Monta link de verificação
        $systemUrl   = self::getSystemUrl();
        $verifyUrl   = rtrim($systemUrl, '/') . '/index.php?m=notreve_whatsapp&nw_action=verify&token=' . urlencode($verToken);

        // Monta e enfileira mensagem
        $data = TemplateParser::buildData('phone_verification', ['userid' => $clientId], [
            'verification_code'  => $code,
            'verification_url'   => $verifyUrl,
            'verification_expiry' => self::CODE_TTL_MINUTES,
        ], $clientId);

        $message    = TemplateParser::parse($template->message, $data, true);
        $clientName = self::resolveClientName($clientId);

        $queueData = [
            'event_name'   => 'phone_verification',
            'client_id'    => $clientId,
            'client_name'  => $clientName,
            'phone'        => $phone,
            'message_type' => 'text',
            'message'      => $message,
            'payload'      => json_encode(['code' => $code]),
            'status'       => 'pending',
        ];

        if (!empty($template->preferred_instance_id)) {
            $queueData['instance_id'] = (int) $template->preferred_instance_id;
        }

        QueueService::add($queueData);

        LogService::debug('Verificação de número enviada para cliente ' . $clientId . ' — telefone ' . $phone);
        return true;
    }

    /**
     * Verifica pelo link recebido via WhatsApp (token de URL).
     * Chamado pelo hook ClientAreaPage quando ?notreve_verify=TOKEN está presente.
     */
    public static function handleVerifyRequest(string $token): void
    {
        $systemUrl = self::getSystemUrl();
        $baseUrl   = rtrim($systemUrl, '/') . '/index.php?m=notreve_whatsapp';

        $record = Capsule::table('mod_notreve_whatsapp_verifications')
            ->where('token', $token)
            ->where('verified', 0)
            ->where('expires_at', '>', date('Y-m-d H:i:s'))
            ->first();

        if (!$record) {
            header('Location: ' . $baseUrl . '&nw_status=verify_expired');
            exit;
        }

        // Marca como verificado
        Capsule::table('mod_notreve_whatsapp_verifications')
            ->where('id', $record->id)
            ->update([
                'verified'    => 1,
                'verified_at' => date('Y-m-d H:i:s'),
                'updated_at'  => date('Y-m-d H:i:s'),
            ]);

        LogService::debug('Número verificado com sucesso para cliente ' . $record->client_id);
        header('Location: ' . $baseUrl . '&nw_status=verify_success');
        exit;
    }

    /**
     * Verifica pelo código numérico de 6 dígitos (usado no admin para verificação manual).
     */
    public static function verifyByCode(int $clientId, string $code): bool
    {
        $record = Capsule::table('mod_notreve_whatsapp_verifications')
            ->where('client_id', $clientId)
            ->where('verified', 0)
            ->where('expires_at', '>', date('Y-m-d H:i:s'))
            ->first();

        if (!$record) {
            return false;
        }

        if ((int) $record->attempts >= self::MAX_ATTEMPTS) {
            return false;
        }

        // Increment atomically only while still under the limit —
        // prevents concurrent requests from bypassing brute-force protection
        $incremented = Capsule::table('mod_notreve_whatsapp_verifications')
            ->where('id', $record->id)
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->increment('attempts');

        if (!$incremented) {
            return false;
        }

        if (!hash_equals((string) $record->code, trim($code))) {
            return false;
        }

        Capsule::table('mod_notreve_whatsapp_verifications')
            ->where('id', $record->id)
            ->update([
                'verified'    => 1,
                'verified_at' => date('Y-m-d H:i:s'),
                'updated_at'  => date('Y-m-d H:i:s'),
            ]);

        return true;
    }

    /**
     * Retorna o status de verificação de um cliente.
     */
    public static function getStatus(int $clientId): ?object
    {
        return Capsule::table('mod_notreve_whatsapp_verifications')
            ->where('client_id', $clientId)
            ->first() ?: null;
    }

    /**
     * Invalida a verificação quando o telefone do cliente é alterado.
     * Deve ser chamado pelo hook ClientEdit.
     */
    public static function invalidate(int $clientId): void
    {
        try {
            Capsule::table('mod_notreve_whatsapp_verifications')
                ->where('client_id', $clientId)
                ->delete();
        } catch (\Exception $e) {
            LogService::debug('PhoneVerification invalidate error: ' . $e->getMessage());
        }
    }

    // -------------------------------------------------------
    // Helpers
    // -------------------------------------------------------

    private static function getSystemUrl(): string
    {
        try {
            $url = Capsule::table('tblconfiguration')
                ->where('setting', 'SystemURL')
                ->value('value');
            return $url ? (string) $url : '';
        } catch (\Exception $e) {
            return '';
        }
    }

    private static function resolveClientName(int $clientId): ?string
    {
        try {
            $c    = Capsule::table('tblclients')->where('id', $clientId)->first(['firstname', 'lastname', 'companyname']);
            if (!$c) return null;
            $name = trim(($c->firstname ?? '') . ' ' . ($c->lastname ?? ''));
            if (!empty($c->companyname)) $name .= ($name ? ' / ' : '') . $c->companyname;
            return $name ?: null;
        } catch (\Exception $e) {
            return null;
        }
    }
}
