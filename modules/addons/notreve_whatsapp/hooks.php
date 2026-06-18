<?php

/**
 * Notreve WhatsApp Plugin for WHMCS — Hooks
 *
 * This file registers WHMCS hooks. Hooks only capture events and
 * enqueue messages. They never send directly via API.
 * All heavy logic is delegated to MessageService.
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly.');
}

use NotreveWhatsapp\MessageService;
use NotreveWhatsapp\SettingsService;
use NotreveWhatsapp\LogService;
use NotreveWhatsapp\QueueWorker;
use NotreveWhatsapp\CronNotificationService;
use NotreveWhatsapp\AutoLoginService;
use NotreveWhatsapp\PhoneVerificationService;
use NotreveWhatsapp\PhoneHelper;
use Illuminate\Database\Capsule\Manager as Capsule;

$addonDir = __DIR__;

// Autoload internal classes
spl_autoload_register(function (string $class) use ($addonDir) {
    $prefix = 'NotreveWhatsapp\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = $addonDir . '/includes/' . $relative . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// -------------------------------------------------------
// Helper to safely register hooks
// -------------------------------------------------------
function nw_add_hook(string $hookName, int $priority, callable $callback): void
{
    add_hook($hookName, $priority, function ($vars) use ($hookName, $callback) {
        try {
            return $callback($vars);
        } catch (\Throwable $e) {
            // Never break WHMCS flow
            try {
                LogService::debug('Hook error [' . $hookName . ']: ' . $e->getMessage());
            } catch (\Throwable $ignored) {
            }
        }
    });
}

// -------------------------------------------------------
// WHMCS Cron integration — processes the queue automatically
// Fires every time the WHMCS cron runs (no separate server cron needed)
// -------------------------------------------------------

nw_add_hook('AfterCronJob', 1, function ($vars) {
    $worker = new QueueWorker();
    $worker->run();

    // Cleanup old logs roughly once per hour (cron runs every 5 min → ~1/12 chance)
    if (rand(1, 12) === 1) {
        $days = (int) SettingsService::get('log_retention_days', '90');
        if ($days > 0) {
            LogService::clearOldLogs($days);
        }
    }
});

// -------------------------------------------------------
// Financial events
// -------------------------------------------------------

nw_add_hook('InvoiceCreated', 1, function ($vars) {
    MessageService::queueEvent('invoice_created', $vars);
});

nw_add_hook('InvoicePaid', 1, function ($vars) {
    MessageService::queueEvent('invoice_paid', $vars);
});

nw_add_hook('InvoicePaymentReminder', 1, function ($vars) {
    MessageService::queueEvent('invoice_payment_reminder', $vars);
});

nw_add_hook('InvoiceOverdue', 1, function ($vars) {
    MessageService::queueEvent('invoice_overdue', $vars);
});

nw_add_hook('InvoiceCancelled', 1, function ($vars) {
    MessageService::queueEvent('invoice_cancelled', $vars);
});

// -------------------------------------------------------
// Ticket events
// -------------------------------------------------------

nw_add_hook('TicketOpen', 1, function ($vars) {
    MessageService::queueEvent('ticket_opened', $vars);
});

nw_add_hook('TicketAdminReply', 1, function ($vars) {
    // userid here is the admin's ID — add ticketid so MessageService can resolve the client
    MessageService::queueEvent('ticket_reply', $vars);
});

nw_add_hook('TicketUserReply', 1, function ($vars) {
    MessageService::queueEvent('ticket_user_reply', $vars);
});

nw_add_hook('TicketClose', 1, function ($vars) {
    MessageService::queueEvent('ticket_closed', $vars);
});

// -------------------------------------------------------
// Account / security events
// -------------------------------------------------------

nw_add_hook('ClientAreaPasswordReset', 1, function ($vars) {
    MessageService::queueEvent('password_changed', $vars);
});

nw_add_hook('ClientAdd', 1, function ($vars) {
    MessageService::queueEvent('client_created', $vars);
});

// -------------------------------------------------------
// Order events
// -------------------------------------------------------

nw_add_hook('OrderCreated', 1, function ($vars) {
    MessageService::queueEvent('order_created', $vars);
});

nw_add_hook('OrderAccepted', 1, function ($vars) {
    MessageService::queueEvent('order_accepted', $vars);
});

// -------------------------------------------------------
// Service events
// -------------------------------------------------------

nw_add_hook('ServiceActivated', 1, function ($vars) {
    MessageService::queueEvent('service_activated', $vars);
});

nw_add_hook('ServiceSuspended', 1, function ($vars) {
    MessageService::queueEvent('service_suspended', $vars);
});

nw_add_hook('ServiceUnsuspended', 1, function ($vars) {
    MessageService::queueEvent('service_unsuspended', $vars);
});

nw_add_hook('ServiceTerminated', 1, function ($vars) {
    MessageService::queueEvent('service_terminated', $vars);
});

// -------------------------------------------------------
// Financial / account credit events
// -------------------------------------------------------

nw_add_hook('AddCredit', 1, function ($vars) {
    MessageService::queueEvent('add_credit', $vars);
});

// -------------------------------------------------------
// Client login
// -------------------------------------------------------

nw_add_hook('ClientLogin', 1, function ($vars) {
    MessageService::queueEvent('client_login', $vars);
});

// -------------------------------------------------------
// Quote events
// -------------------------------------------------------

nw_add_hook('QuoteCreated', 1, function ($vars) {
    MessageService::queueEvent('quote_created', $vars);
});

nw_add_hook('QuoteStatusChange', 1, function ($vars) {
    MessageService::queueEvent('quote_status_change', $vars);
});

// -------------------------------------------------------
// Daily cron — time-based notifications (late invoices,
// expiring domains, pending orders, follow-ups, birthdays)
// -------------------------------------------------------

nw_add_hook('DailyCronJob', 1, function ($vars) {
    CronNotificationService::run();
    AutoLoginService::cleanup();
});

// -------------------------------------------------------
// Admin client profile actions — visual nativo do tema WHMCS
//
// Regra de design:
// - Não força CSS, classes de botão, cards, gradiente ou ícones próprios.
// - Retorna apenas links simples para o hook oficial AdminAreaClientSummaryActionLinks.
// - O template admin ativo do WHMCS decide espaçamento, lista, fonte, cores e ícones.
// -------------------------------------------------------

add_hook('AdminAreaClientSummaryActionLinks', 1, function ($vars) {
    try {
        $clientId = (int) ($vars['userid'] ?? 0);
        if (!$clientId) {
            return [];
        }

        try { \NotreveWhatsapp\Installer::ensureNewTables(); } catch (\Throwable $ignored) {}

        $client = Capsule::table('tblclients')
            ->where('id', $clientId)
            ->first(['phonenumber']);

        $cc    = SettingsService::get('default_country_code', '55');
        $phone = ($client && !empty($client->phonenumber))
            ? PhoneHelper::normalize($client->phonenumber, $cc)
            : null;

        $links = [];
        $redirectBack = 'clientssummary.php?userid=' . $clientId;
        $addonUrl = 'addonmodules.php?module=notreve_whatsapp';

        if ($phone) {
            $safePhone = htmlspecialchars($phone, ENT_QUOTES, 'UTF-8');
            $links[] = '<a href="https://wa.me/' . $safePhone . '" target="_blank" rel="noopener">📱 Abrir WhatsApp</a>';

            $links[] = '<a href="' . $addonUrl . '&amp;action=send_autologin&amp;client_id=' . $clientId
                . '&amp;redirect_back=' . rawurlencode($redirectBack)
                . '" onclick="return confirm(\'Enviar link de acesso automático via WhatsApp para este cliente?\');">🔐 Enviar acesso automático</a>';

            $links[] = '<a href="' . $addonUrl . '&amp;action=send_verification&amp;client_id=' . $clientId
                . '&amp;redirect_back=' . rawurlencode($redirectBack)
                . '" onclick="return confirm(\'Enviar código/link de verificação via WhatsApp para este cliente?\');">📨 Enviar verificação WhatsApp</a>';

            $links[] = '<a href="' . $addonUrl . '&amp;action=verify_manual&amp;client_id=' . $clientId
                . '&amp;redirect_back=' . rawurlencode($redirectBack)
                . '">✅ Confirmar código manual</a>';
        } else {
            $links[] = '<a href="clientssummary.php?userid=' . $clientId . '#tab=profile">Notreve WhatsApp: cadastrar telefone</a>';
        }

        if (!SettingsService::isEnabled()) {
            $links[] = '<a href="' . $addonUrl . '&amp;action=settings">Notreve WhatsApp: configurar módulo</a>';
        }

        return $links;

    } catch (\Throwable $e) {
        LogService::debug('AdminAreaClientSummaryActionLinks error: ' . $e->getMessage());
        return [];
    }
});

// -------------------------------------------------------
// Detecta mudança de telefone → invalida verificação
// -------------------------------------------------------

nw_add_hook('ClientEdit', 1, function ($vars) {
    $clientId = (int) ($vars['userid'] ?? 0);
    if (!$clientId) {
        return;
    }

    // Verifica se o cliente tinha número verificado
    $verStatus = PhoneVerificationService::getStatus($clientId);
    if (!$verStatus) {
        return;
    }

    // Compara o telefone atual (normalizado) com o verificado
    $newPhone = $vars['phonenumber'] ?? '';
    if (empty($newPhone)) {
        return;
    }

    $cc         = SettingsService::get('default_country_code', '55');
    $normalized = PhoneHelper::normalize($newPhone, $cc);

    if ($normalized && $normalized !== $verStatus->phone) {
        // Telefone mudou — invalida a verificação anterior
        PhoneVerificationService::invalidate($clientId);
        try { \NotreveWhatsapp\PhoneResolverService::invalidateClient($clientId); } catch (\Throwable $ignored) {}
        LogService::debug('Verificação/cache WhatsApp invalidados: cliente ' . $clientId . ' alterou o telefone');
    }
});

// -------------------------------------------------------
// Área do cliente — intercepta link de autologin e de
// verificação de número quando o cliente acessa a URL
// -------------------------------------------------------

add_hook('ClientAreaPage', 1, function ($vars) {
    try {
        // Auto-login via token seguro
        $token = $_GET['notreve_token'] ?? '';
        if (!empty($token) && !isset($_SESSION['uid'])) {
            AutoLoginService::handleRequest($token);
            return; // handleRequest termina com exit ou redirect
        }

        // Verificação de número via link do WhatsApp
        $verifyToken = $_GET['notreve_verify'] ?? '';
        if (!empty($verifyToken)) {
            PhoneVerificationService::handleVerifyRequest($verifyToken);
            return;
        }

    } catch (\Throwable $e) {
        LogService::debug('ClientAreaPage hook error: ' . $e->getMessage());
    }
});

// -------------------------------------------------------
// Admin client summary transient notices
// Shows a small native Bootstrap/WHMCS alert only after quick actions redirect back.
// -------------------------------------------------------
add_hook('AdminAreaClientSummaryPage', 1, function ($vars) {
    try {
        $messages = [
            'autologin_sent'    => ['success', 'Notreve WhatsApp: link de acesso automático enviado para a fila com sucesso.'],
            'autologin_error'   => ['danger',  'Notreve WhatsApp: não foi possível gerar/enfileirar o link de acesso automático. Verifique os logs do módulo.'],
            'verify_sent'       => ['success', 'Notreve WhatsApp: código/link de verificação enviado para a fila com sucesso.'],
            'verify_error'      => ['danger',  'Notreve WhatsApp: não foi possível enviar a verificação. Verifique telefone, template e instância.'],
            'verified'          => ['success', 'Notreve WhatsApp: número confirmado manualmente com sucesso.'],
            'verify_code_error' => ['danger',  'Notreve WhatsApp: código inválido, expirado ou excedeu o limite de tentativas.'],
        ];

        foreach ($messages as $param => $data) {
            if (!isset($_GET[$param])) {
                continue;
            }
            [$type, $text] = $data;
            return '<div class="alert alert-' . $type . '" style="margin:10px 0;">'
                . '<button type="button" class="close" data-dismiss="alert" aria-label="Fechar">&times;</button>'
                . htmlspecialchars($text, ENT_QUOTES, 'UTF-8')
                . '</div>';
        }
    } catch (\Throwable $e) {
        try { LogService::debug('AdminAreaClientSummaryPage notice error: ' . $e->getMessage()); } catch (\Throwable $ignored) {}
    }

    return '';
});
