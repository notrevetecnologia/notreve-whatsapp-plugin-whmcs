<?php

namespace NotreveWhatsapp;

use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * SecureAutoLogin — gera um link de acesso temporário enviado via WhatsApp.
 *
 * Fluxo:
 *  1. Admin clica "Enviar link de acesso" no perfil do cliente.
 *  2. Geramos um token aleatório de 64 chars e salvamos no banco (72h de validade).
 *  3. Enfileiramos uma mensagem WhatsApp com a URL contendo o token.
 *  4. O cliente clica no link → hook ClientAreaPage intercepta → valida token →
 *     chama CreateSsoToken do WHMCS → redireciona → cliente entra logado.
 *  5. Token é marcado como usado (single-use).
 */
class AutoLoginService
{
    private const TOKEN_TTL_HOURS = 72;

    /**
     * Gera um token para o cliente, enfileira a mensagem WhatsApp e retorna o token.
     * Retorna null se não houver template ativo ou telefone cadastrado.
     */
    public static function generate(int $clientId): ?string
    {
        if (!SettingsService::isEnabled()) {
            return null;
        }

        $template = Capsule::table('mod_notreve_whatsapp_templates')
            ->where('event_name', 'autologin_link')
            ->where('enabled', 1)
            ->first();

        if (!$template) {
            return null;
        }

        // Resolve phone
        $phone = self::resolvePhone($clientId);
        if (!$phone) {
            return null;
        }

        // Generate secure token
        $token     = bin2hex(random_bytes(32)); // 64-char hex
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . self::TOKEN_TTL_HOURS . ' hours'));
        $now       = date('Y-m-d H:i:s');

        // Store token (replace any existing pending token for this client)
        Capsule::table('mod_notreve_whatsapp_autologin_tokens')
            ->where('client_id', $clientId)
            ->where('used', 0)
            ->delete();

        Capsule::table('mod_notreve_whatsapp_autologin_tokens')->insert([
            'client_id'  => $clientId,
            'token'      => $token,
            'used'       => 0,
            'expires_at' => $expiresAt,
            'created_at' => $now,
        ]);

        // Build login URL
        $systemUrl = self::getSystemUrl();
        $loginUrl  = rtrim($systemUrl, '/') . '/index.php?m=notreve_whatsapp&nw_action=autologin&token=' . urlencode($token);

        // Build and enqueue message
        $data = TemplateParser::buildData('autologin_link', ['userid' => $clientId], [
            'autologin_url'     => $loginUrl,
            'autologin_expiry'  => self::TOKEN_TTL_HOURS,
        ], $clientId);

        $message    = TemplateParser::parse($template->message, $data, true);
        $clientName = self::resolveClientName($clientId);

        $queueData = [
            'event_name'  => 'autologin_link',
            'client_id'   => $clientId,
            'client_name' => $clientName,
            'phone'       => $phone,
            'message_type' => 'text',
            'message'     => $message,
            'payload'     => json_encode(['token' => $token]),
            'status'      => 'pending',
        ];

        if (!empty($template->preferred_instance_id)) {
            $queueData['instance_id'] = (int) $template->preferred_instance_id;
        }

        QueueService::add($queueData);

        return $token;
    }

    /**
     * Intercepta a requisição do cliente na área do cliente.
     * Se o token for válido, gera SSO do WHMCS e redireciona o cliente para dentro.
     * Chamado pelo hook ClientAreaPage.
     */
    public static function handleRequest(string $token): void
    {
        if (empty($token)) {
            return;
        }

        $record = Capsule::table('mod_notreve_whatsapp_autologin_tokens')
            ->where('token', $token)
            ->where('used', 0)
            ->where('expires_at', '>', date('Y-m-d H:i:s'))
            ->first();

        if (!$record) {
            // Token inválido ou expirado — redireciona para login normal
            header('Location: ' . rtrim(self::getSystemUrl(), '/') . '/index.php?m=notreve_whatsapp&nw_status=autologin_expired');
            exit;
        }

        // Marca como usado antes de processar (evita race condition)
        Capsule::table('mod_notreve_whatsapp_autologin_tokens')
            ->where('id', $record->id)
            ->update(['used' => 1, 'used_at' => date('Y-m-d H:i:s')]);

        // Cria SSO token do WHMCS (disponível desde WHMCS 7.7)
        if (function_exists('localAPI')) {
            $ssoResult = localAPI('CreateSsoToken', [
                'client_id'   => (int) $record->client_id,
                'destination' => 'clientarea:dashboard',
            ]);

            if (($ssoResult['result'] ?? '') === 'success' && !empty($ssoResult['redirect_url'])) {
                LogService::debug('AutoLogin SSO gerado para cliente ' . $record->client_id);
                header('Location: ' . $ssoResult['redirect_url']);
                exit;
            }

            if (!empty($ssoResult['message'])) {
                LogService::debug('AutoLogin CreateSsoToken erro para cliente ' . $record->client_id . ': ' . $ssoResult['message']);
            } else {
                LogService::debug('AutoLogin CreateSsoToken resposta inesperada para cliente ' . $record->client_id . ': ' . json_encode($ssoResult));
            }
        }

        // Fallback: redireciona para login com mensagem
        LogService::debug('AutoLogin: CreateSsoToken não disponível ou falhou para cliente ' . $record->client_id);
        header('Location: ' . rtrim(self::getSystemUrl(), '/') . '/index.php?m=notreve_whatsapp&nw_status=autologin_error');
        exit;
    }

    /**
     * Remove tokens expirados. Chamado periodicamente pelo cron.
     */
    public static function cleanup(): void
    {
        try {
            Capsule::table('mod_notreve_whatsapp_autologin_tokens')
                ->where('expires_at', '<', date('Y-m-d H:i:s'))
                ->delete();
        } catch (\Exception $e) {
            LogService::debug('AutoLogin cleanup error: ' . $e->getMessage());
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

    private static function resolvePhone(int $clientId): ?string
    {
        try {
            $pref = Capsule::table('mod_notreve_whatsapp_client_preferences')
                ->where('client_id', $clientId)
                ->first();

            if ($pref && !(bool) $pref->whatsapp_enabled) {
                return null;
            }

            $rawPhone = (!empty($pref->phone_override))
                ? $pref->phone_override
                : (Capsule::table('tblclients')->where('id', $clientId)->value('phonenumber') ?? '');

            if (empty($rawPhone)) {
                return null;
            }

            $cc = SettingsService::get('default_country_code', '55');
            return PhoneHelper::normalize($rawPhone, $cc) ?: null;
        } catch (\Exception $e) {
            return null;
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
