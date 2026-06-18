<?php

/**
 * Notreve WhatsApp Plugin for WHMCS
 * WHMCS Addon Module entry point.
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly.');
}

use WHMCS\Database\Capsule;
use NotreveWhatsapp\Installer;
use NotreveWhatsapp\SettingsService;
use NotreveWhatsapp\InstanceService;
use NotreveWhatsapp\QueueService;
use NotreveWhatsapp\LogService;
use NotreveWhatsapp\SecurityHelper;
use NotreveWhatsapp\Helpers;
use NotreveWhatsapp\TemplateParser;
use NotreveWhatsapp\ApiClient;
use NotreveWhatsapp\PhoneHelper;
use NotreveWhatsapp\QueueWorker;
use NotreveWhatsapp\AutoLoginService;
use NotreveWhatsapp\PhoneVerificationService;

// Autoload
$addonDir = __DIR__;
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
// Module config
// -------------------------------------------------------
function notreve_whatsapp_config(): array
{
    // Detect WHMCS admin language and load matching lang file
    $language = isset($GLOBALS['CONFIG']['Language'])
        ? strtolower((string) $GLOBALS['CONFIG']['Language'])
        : 'english';

    $supportedLangs = ['english', 'portuguese-br', 'portuguese-pt'];
    if (!in_array($language, $supportedLangs, true)) {
        $language = 'english';
    }

    $authorHtml = '<a href="https://whatsapp.notreve.com.br" target="_blank" rel="noopener">'
        . '<img src="https://notreve.com.br/assets/img/logo.png?v=2" height="32" style="max-height:32px;vertical-align:middle;display:block;" alt="Notreve Tecnologia"'
        . ' onerror="this.outerHTML=\'<strong>Notreve Tecnologia</strong>\'">'
        . '</a>';

    $description = '<strong>Notreve WhatsApp</strong> — Notificações automáticas via WhatsApp para os seus clientes.'
        . '<br>Suporta múltiplas instâncias, balanceamento de carga, fila assíncrona, '
        . 'templates editáveis, envio de PDF de faturas, logs detalhados e '
        . 'notificações por cron (faturas em atraso, domínios expirando, aniversários e mais).'
        . '<br><br>'
        . '<a href="https://whatsapp.notreve.com.br" target="_blank" rel="noopener">whatsapp.notreve.com.br</a>';

    return [
        'name'        => 'Notreve WhatsApp',
        'description' => $description,
        'version'     => '1.0.0',
        'author'      => $authorHtml,
        'author_url'  => 'https://whatsapp.notreve.com.br',
        'language'    => $language,
        'fields'      => [
            'info' => [
                'FriendlyName' => 'Notreve WhatsApp',
                'Description'  => '<div style="padding:10px 0;">'
                    . '<strong>Plugin configurado e pronto para uso.</strong><br>'
                    . 'Acesse o painel do addon para configurar instâncias, templates e visualizar logs.'
                    . '</div>',
                'Type'         => 'System',
                'Default'      => '',
            ],
        ],
    ];
}

// -------------------------------------------------------
// Activate
// -------------------------------------------------------
function notreve_whatsapp_activate(): array
{
    $result = Installer::install();
    if ($result['status'] === 'error') {
        return ['status' => 'error', 'description' => $result['description']];
    }
    return ['status' => 'success', 'description' => 'Plugin ativado com sucesso.'];
}

// -------------------------------------------------------
// Deactivate
// -------------------------------------------------------
function notreve_whatsapp_deactivate(): array
{
    return ['status' => 'success', 'description' => 'Plugin desativado. Dados preservados.'];
}


// -------------------------------------------------------
// Client Area public router
// -------------------------------------------------------
function notreve_whatsapp_clientarea(array $vars): array
{
    // Public entry used by WhatsApp secure links.
    // URL examples:
    // index.php?m=notreve_whatsapp&nw_action=autologin&token=...
    // index.php?m=notreve_whatsapp&nw_action=verify&token=...
    $action = isset($_GET['nw_action']) ? preg_replace('/[^a-z_]/', '', (string) $_GET['nw_action']) : '';
    $token  = isset($_GET['token']) ? trim((string) $_GET['token']) : '';

    try {
        try { Installer::ensureNewTables(); } catch (\Throwable $ignored) {}

        if ($action === 'autologin' && $token !== '') {
            AutoLoginService::handleRequest($token);
            exit;
        }

        if ($action === 'verify' && $token !== '') {
            PhoneVerificationService::handleVerifyRequest($token);
            exit;
        }
    } catch (\Throwable $e) {
        try { LogService::debug('ClientArea public router error: ' . $e->getMessage()); } catch (\Throwable $ignored) {}
        return nw_public_message('Erro ao processar solicitação', 'Não foi possível processar este link. Solicite um novo link ou entre em contato com o suporte.', 'danger');
    }

    $status = isset($_GET['nw_status']) ? preg_replace('/[^a-z_]/', '', (string) $_GET['nw_status']) : '';

    switch ($status) {
        case 'verify_success':
            return nw_public_message('WhatsApp verificado com sucesso', 'Seu número de WhatsApp foi confirmado com sucesso. Você já pode fechar esta página.', 'success');
        case 'verify_expired':
            return nw_public_message('Link de verificação expirado', 'Este link de verificação é inválido, expirou ou já foi utilizado. Solicite um novo link.', 'warning');
        case 'autologin_expired':
            return nw_public_message('Link de acesso expirado', 'Este link de acesso é inválido, expirou ou já foi utilizado. Solicite um novo link de acesso.', 'warning');
        case 'autologin_error':
            return nw_public_message('Não foi possível acessar automaticamente', 'O link foi reconhecido, mas o WHMCS não autorizou o login automático. Solicite um novo link ou acesse com e-mail e senha.', 'danger');
        default:
            return nw_public_message('Notreve WhatsApp', 'Link inválido ou incompleto.', 'info');
    }
}

function nw_public_message(string $title, string $message, string $type = 'info'): array
{
    return [
        'pagetitle'    => $title,
        'breadcrumb'   => ['index.php?m=notreve_whatsapp' => 'Notreve WhatsApp'],
        'templatefile' => 'templates/public_message',
        'requirelogin' => false,
        'forcessl'     => true,
        'vars'         => [
            'nwTitle'   => $title,
            'nwMessage' => $message,
            'nwType'    => $type,
        ],
    ];
}

// -------------------------------------------------------
// Output (admin panel router)
// -------------------------------------------------------
function notreve_whatsapp_output(array $vars): void
{
    $moduleLink = $vars['modulelink'];
    $action     = isset($_REQUEST['action']) ? SecurityHelper::sanitize($_REQUEST['action']) : 'dashboard';

    // Ensure newly added default templates exist in DB
    try { Installer::ensureDefaultTemplates(); } catch (\Throwable $ignored) {}
    try { Installer::ensureSchema(); } catch (\Throwable $ignored) {}
    try { Installer::ensureNewTables(); } catch (\Throwable $ignored) {}

    // Handle POST actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        nw_handle_post($action, $moduleLink);
        return;
    }

    // Handle admin quick actions triggered from Client Summary action links.
    // These links intentionally use GET so they can inherit the active WHMCS admin theme
    // without injecting custom buttons, forms, CSS or JavaScript into the client summary page.
    $adminQuickActions = ['send_autologin', 'send_verification'];
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && in_array($action, $adminQuickActions, true)) {
        nw_handle_post($action, $moduleLink);
        return;
    }

    // Handle GET sub-actions (queue/instance delete etc.)
    $subaction = isset($_GET['subaction']) ? SecurityHelper::sanitize($_GET['subaction']) : '';

    // AJAX requests return JSON and exit immediately
    if ($subaction === 'ajax_client_search') {
        nw_ajax_client_search();
        return;
    }

    $redirectSubactions = ['delete', 'requeue', 'cancel', 'requeue_bulk', 'cancel_bulk', 'send_now', 'test_connection'];
    if ($subaction && in_array($subaction, $redirectSubactions, true)) {
        nw_handle_get_subaction($action, $subaction, $moduleLink);
        return;
    }

    nw_render_nav($moduleLink, $action);

    switch ($action) {
        case 'settings':  nw_render_settings($moduleLink);  break;
        case 'instances': nw_render_instances($moduleLink); break;
        case 'templates': nw_render_templates($moduleLink); break;
        case 'queue':     nw_render_queue($moduleLink);     break;
        case 'logs':          nw_render_logs($moduleLink);          break;
        case 'test':          nw_render_test($moduleLink);          break;
        case 'communication': nw_render_communication($moduleLink); break;
        case 'verify_manual': nw_render_verify_manual($moduleLink); break;
        default:              nw_render_dashboard($moduleLink);
    }
}

// -------------------------------------------------------
// AJAX: client search for Comunicação "specific clients"
// -------------------------------------------------------
function nw_ajax_client_search(): void
{
    header('Content-Type: application/json; charset=utf-8');
    $q = trim($_GET['q'] ?? '');
    if (strlen($q) < 2) {
        echo json_encode(['results' => []]);
        exit;
    }
    try {
        $rows = \Illuminate\Database\Capsule\Manager::table('tblclients')
            ->where(function ($query) use ($q) {
                $query->where('firstname', 'like', '%' . $q . '%')
                      ->orWhere('lastname', 'like', '%' . $q . '%')
                      ->orWhere('companyname', 'like', '%' . $q . '%')
                      ->orWhere('email', 'like', '%' . $q . '%');
                if (is_numeric($q)) {
                    $query->orWhere('id', (int)$q);
                }
            })
            ->orderBy('firstname')
            ->limit(15)
            ->get(['id', 'firstname', 'lastname', 'companyname', 'email', 'status'])
            ->toArray();

        $results = [];
        foreach ($rows as $c) {
            $name = trim(($c->firstname ?? '') . ' ' . ($c->lastname ?? ''));
            if (!empty($c->companyname)) {
                $name .= ($name ? ' / ' : '') . $c->companyname;
            }
            $results[] = [
                'id'     => (int)$c->id,
                'name'   => $name,
                'email'  => $c->email ?? '',
                'status' => $c->status ?? '',
            ];
        }
        echo json_encode(['results' => $results]);
    } catch (\Exception $e) {
        echo json_encode(['results' => []]);
    }
    exit;
}

// -------------------------------------------------------
// Navigation
// -------------------------------------------------------
function nw_render_nav(string $moduleLink, string $current): void
{
    $items = [
        'dashboard' => ['label' => 'Dashboard',      'icon' => 'tachometer'],
        'settings'  => ['label' => 'Configurações',  'icon' => 'cog'],
        'instances' => ['label' => 'Instâncias',     'icon' => 'plug'],
        'templates' => ['label' => 'Templates',       'icon' => 'envelope-o'],
        'queue'     => ['label' => 'Fila',            'icon' => 'list-ol'],
        'logs'      => ['label' => 'Logs',            'icon' => 'history'],
        'test'          => ['label' => 'Teste de Envio',  'icon' => 'paper-plane-o'],
        'communication' => ['label' => 'Comunicação',     'icon' => 'bullhorn'],
    ];

    echo '<div style="margin-bottom:20px; padding-bottom:5px; border-bottom:2px solid #e7e7e7;">';
    echo '<ul class="nav nav-pills">';
    foreach ($items as $key => $item) {
        $active = $current === $key ? ' class="active"' : '';
        echo '<li' . $active . '>';
        echo '<a href="' . $moduleLink . '&amp;action=' . $key . '">';
        echo '<i class="fa fa-' . $item['icon'] . '"></i> ' . $item['label'];
        echo '</a></li>';
    }
    echo '</ul></div>';
}

// -------------------------------------------------------
// POST / GET sub-action dispatchers
// -------------------------------------------------------
function nw_handle_post(string $action, string $moduleLink): void
{
    switch ($action) {
        case 'settings':       nw_post_settings($moduleLink);       break;
        case 'upgrade_db':     nw_post_upgrade_db($moduleLink);     break;
        case 'instances':      nw_post_instances($moduleLink);      break;
        case 'templates':      nw_post_templates($moduleLink);      break;
        case 'queue':          nw_post_queue($moduleLink);          break;
        case 'test':           nw_post_test($moduleLink);           break;
        case 'communication':  nw_post_communication($moduleLink);  break;
        case 'send_autologin': nw_post_send_autologin($moduleLink); break;
        case 'send_verification': nw_post_send_verification($moduleLink); break;
        case 'verify_code':    nw_post_verify_code($moduleLink);    break;
        default:
            header('Location: ' . $moduleLink . '&action=dashboard');
            exit;
    }
}

// -------------------------------------------------------
// SecureAutoLogin — envia link de acesso via WhatsApp
// -------------------------------------------------------
function nw_post_send_autologin(string $moduleLink): void
{
    $clientId     = (int) ($_REQUEST['client_id'] ?? 0);
    $redirectBack = SecurityHelper::sanitize($_REQUEST['redirect_back'] ?? '');
    if ($redirectBack && (strpos($redirectBack, '://') !== false || strpos($redirectBack, '//') === 0)) {
        $redirectBack = '';
    }

    if ($clientId > 0) {
        $token = \NotreveWhatsapp\AutoLoginService::generate($clientId);
        $status = $token ? 'autologin_sent' : 'autologin_error';
    } else {
        $status = 'autologin_error';
    }

    $back = $redirectBack ?: ($moduleLink . '&action=dashboard');
    header('Location: ' . $back . (strpos($back, '?') !== false ? '&' : '?') . $status . '=1');
    exit;
}

// -------------------------------------------------------
// Verificação de número — envia código 6 dígitos via WhatsApp
// -------------------------------------------------------
function nw_post_send_verification(string $moduleLink): void
{
    $clientId     = (int) ($_REQUEST['client_id'] ?? 0);
    $redirectBack = SecurityHelper::sanitize($_REQUEST['redirect_back'] ?? '');
    if ($redirectBack && (strpos($redirectBack, '://') !== false || strpos($redirectBack, '//') === 0)) {
        $redirectBack = '';
    }

    if ($clientId > 0) {
        $ok     = \NotreveWhatsapp\PhoneVerificationService::sendCode($clientId);
        $status = $ok ? 'verify_sent' : 'verify_error';
    } else {
        $status = 'verify_error';
    }

    $back = $redirectBack ?: ($moduleLink . '&action=dashboard');
    header('Location: ' . $back . (strpos($back, '?') !== false ? '&' : '?') . $status . '=1');
    exit;
}

// -------------------------------------------------------
// Confirma código de verificação digitado pelo admin
// -------------------------------------------------------
function nw_post_verify_code(string $moduleLink): void
{
    $clientId     = (int) ($_POST['client_id'] ?? 0);
    $code         = SecurityHelper::sanitize($_POST['code'] ?? '');
    $redirectBack = SecurityHelper::sanitize($_POST['redirect_back'] ?? '');
    if ($redirectBack && (strpos($redirectBack, '://') !== false || strpos($redirectBack, '//') === 0)) {
        $redirectBack = '';
    }

    if ($clientId > 0 && $code !== '') {
        $ok     = \NotreveWhatsapp\PhoneVerificationService::verifyByCode($clientId, $code);
        $status = $ok ? 'verified=1' : 'verify_code_error=1';
    } else {
        $status = 'verify_code_error=1';
    }

    $back = $redirectBack ?: ($moduleLink . '&action=dashboard');
    header('Location: ' . $back . (strpos($back, '?') !== false ? '&' : '?') . $status);
    exit;
}

function nw_handle_get_subaction(string $action, string $subaction, string $moduleLink): void
{
    if ($action === 'queue') {
        $id = (int)($_GET['id'] ?? 0);
        if ($subaction === 'requeue' && $id > 0)  QueueService::requeue($id);
        if ($subaction === 'cancel'  && $id > 0)  QueueService::markCancelled($id);
        if ($subaction === 'delete'  && $id > 0)  QueueService::delete($id);
        if ($subaction === 'requeue' || $subaction === 'cancel' || $subaction === 'delete') {
            header('Location: ' . $moduleLink . '&action=queue');
            exit;
        }
        if ($subaction === 'requeue_bulk') {
            $bulkStatus = SecurityHelper::sanitize($_GET['status'] ?? 'failed');
            QueueService::requeueByStatus($bulkStatus);
            header('Location: ' . $moduleLink . '&action=queue');
            exit;
        }
        if ($subaction === 'cancel_bulk') {
            $bulkStatus = SecurityHelper::sanitize($_GET['status'] ?? 'pending');
            QueueService::cancelByStatus($bulkStatus);
            header('Location: ' . $moduleLink . '&action=queue');
            exit;
        }
        if ($subaction === 'send_now' && $id > 0) {
            $worker = new QueueWorker();
            $res    = $worker->processSingleById($id);
            $ok     = $res['success'] ? '1' : '0';
            $msg    = urlencode($res['message']);
            header('Location: ' . $moduleLink . '&action=queue&send_ok=' . $ok . '&send_msg=' . $msg . '&id=' . $id);
            exit;
        }
        header('Location: ' . $moduleLink . '&action=queue');
        exit;
    }
    if ($action === 'instances') {
        $id = (int)($_GET['id'] ?? 0);
        if ($subaction === 'delete' && $id > 0) {
            InstanceService::delete($id);
            header('Location: ' . $moduleLink . '&action=instances');
            exit;
        }
        if ($subaction === 'test_connection' && $id > 0) {
            $inst = InstanceService::getById($id);
            if ($inst && !empty($inst->api_base_url)) {
                $client = new ApiClient($inst->api_base_url, $inst->api_token, $inst->instance_id ?? '');
                $result = $client->testConnection();
                if ($result['success']) {
                    $raw       = $result['raw'] ?? [];
                    $connected = isset($raw['Connected']) ? (bool)$raw['Connected'] : true;
                    $loggedIn  = isset($raw['LoggedIn'])  ? (bool)$raw['LoggedIn']  : true;
                    if ($connected && $loggedIn) {
                        $newStatus = 'connected';
                        $msg       = 'Conectado e autenticado';
                    } elseif ($connected) {
                        $newStatus = 'error';
                        $msg       = 'Conectado mas não autenticado no WhatsApp';
                    } else {
                        $newStatus = 'error';
                        $msg       = 'Instância não conectada';
                    }
                    InstanceService::updateStatus($id, $newStatus);
                    header('Location: ' . $moduleLink . '&action=instances&test_id=' . $id . '&test_ok=1&test_msg=' . urlencode($msg));
                } else {
                    InstanceService::updateStatus($id, 'error', $result['error_message'] ?? '');
                    $err = substr($result['error_message'] ?? 'Falha na conexão', 0, 150);
                    header('Location: ' . $moduleLink . '&action=instances&test_id=' . $id . '&test_ok=0&test_msg=' . urlencode($err));
                }
            } else {
                header('Location: ' . $moduleLink . '&action=instances&test_id=' . $id . '&test_ok=0&test_msg=' . urlencode('Instância não encontrada ou URL não configurada'));
            }
            exit;
        }
    }
}

// -------------------------------------------------------
// Verificação manual de número no admin
// -------------------------------------------------------
function nw_render_verify_manual(string $moduleLink): void
{
    $clientId = (int) ($_REQUEST['client_id'] ?? 0);
    $redirectBack = SecurityHelper::sanitize($_REQUEST['redirect_back'] ?? '');
    if ($redirectBack && (strpos($redirectBack, '://') !== false || strpos($redirectBack, '//') === 0)) {
        $redirectBack = '';
    }

    if ($clientId <= 0) {
        echo '<div class="alert alert-danger">Cliente inválido para verificação de WhatsApp.</div>';
        return;
    }

    try { Installer::ensureNewTables(); } catch (\Throwable $ignored) {}

    $client = \Illuminate\Database\Capsule\Manager::table('tblclients')
        ->where('id', $clientId)
        ->first(['id', 'firstname', 'lastname', 'companyname', 'email', 'phonenumber']);

    if (!$client) {
        echo '<div class="alert alert-danger">Cliente não encontrado.</div>';
        return;
    }

    $name = trim(($client->firstname ?? '') . ' ' . ($client->lastname ?? ''));
    if (!empty($client->companyname)) {
        $name .= ($name ? ' / ' : '') . $client->companyname;
    }

    $cc = SettingsService::get('default_country_code', '55');
    $phone = !empty($client->phonenumber) ? PhoneHelper::normalize($client->phonenumber, $cc) : '';
    $status = PhoneVerificationService::getStatus($clientId);

    $isVerified = $status && (int) ($status->verified ?? 0) === 1;
    $expiresAt = $status->expires_at ?? null;
    $attempts = $status->attempts ?? 0;

    $back = $redirectBack ?: ('clientssummary.php?userid=' . $clientId);
    $sendUrl = $moduleLink . '&action=send_verification&client_id=' . $clientId . '&redirect_back=' . rawurlencode($moduleLink . '&action=verify_manual&client_id=' . $clientId . '&redirect_back=' . rawurlencode($back));

    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>✅ Verificar número WhatsApp</strong></div>';
    echo '<div class="panel-body">';

    if (isset($_GET['verify_sent'])) {
        echo '<div class="alert alert-success">Código/link de verificação enviado para a fila com sucesso.</div>';
    } elseif (isset($_GET['verify_error'])) {
        echo '<div class="alert alert-danger">Não foi possível enviar a verificação. Verifique telefone, template, instância e logs.</div>';
    } elseif (isset($_GET['verify_code_error'])) {
        echo '<div class="alert alert-danger">Código inválido, expirado ou limite de tentativas excedido.</div>';
    }

    echo '<p>Use esta tela para enviar o código/link de verificação e, se necessário, confirmar manualmente o código de 6 dígitos recebido pelo cliente.</p>';

    echo '<table class="table table-striped table-condensed" style="max-width:720px;">';
    echo '<tr><td style="width:180px;"><strong>Cliente</strong></td><td>' . htmlspecialchars($name ?: ('Cliente #' . $clientId), ENT_QUOTES, 'UTF-8') . '</td></tr>';
    echo '<tr><td><strong>E-mail</strong></td><td>' . htmlspecialchars((string) ($client->email ?? ''), ENT_QUOTES, 'UTF-8') . '</td></tr>';
    echo '<tr><td><strong>Telefone</strong></td><td>' . htmlspecialchars((string) ($client->phonenumber ?? ''), ENT_QUOTES, 'UTF-8') . ($phone ? ' <span class="label label-info">' . htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') . '</span>' : '') . '</td></tr>';
    echo '<tr><td><strong>Status</strong></td><td>';
    if ($isVerified) {
        echo '<span class="label label-success">Verificado</span>';
    } elseif ($status) {
        echo '<span class="label label-warning">Pendente</span>';
        if ($expiresAt) {
            echo ' <small>Expira em: ' . htmlspecialchars((string) $expiresAt, ENT_QUOTES, 'UTF-8') . '</small>';
        }
        echo ' <small>Tentativas: ' . (int) $attempts . '</small>';
    } else {
        echo '<span class="label label-default">Não iniciado</span>';
    }
    echo '</td></tr>';
    echo '</table>';

    if (!$phone) {
        echo '<div class="alert alert-warning">Este cliente não possui telefone válido cadastrado. Cadastre o telefone antes de enviar a verificação.</div>';
    }

    echo '<p>';
    if ($phone) {
        echo '<a class="btn btn-primary" href="' . htmlspecialchars($sendUrl, ENT_QUOTES, 'UTF-8') . '" onclick="return confirm(\'Enviar novo código/link de verificação via WhatsApp para este cliente?\');">📨 Enviar código/link pelo WhatsApp</a> ';
    }
    echo '<a class="btn btn-default" href="' . htmlspecialchars($back, ENT_QUOTES, 'UTF-8') . '">Voltar ao resumo do cliente</a>';
    echo '</p>';

    echo '<hr>';
    echo '<form method="post" action="' . htmlspecialchars($moduleLink, ENT_QUOTES, 'UTF-8') . '&action=verify_code" class="form-inline">';
    echo '<input type="hidden" name="client_id" value="' . $clientId . '">';
    echo '<input type="hidden" name="redirect_back" value="' . htmlspecialchars($back, ENT_QUOTES, 'UTF-8') . '">';
    echo '<div class="form-group">';
    echo '<label for="nw_verification_code">Código recebido:</label> ';
    echo '<input type="text" name="code" id="nw_verification_code" class="form-control" maxlength="6" pattern="[0-9]{6}" placeholder="Código de 6 dígitos" autocomplete="one-time-code"> ';
    echo '</div> ';
    echo '<button type="submit" class="btn btn-success">✅ Confirmar código</button>';
    echo '</form>';

    echo '</div></div>';
}

// -------------------------------------------------------
// Dashboard
// -------------------------------------------------------
function nw_render_dashboard(string $moduleLink): void
{
    $isEnabled       = SettingsService::isEnabled();
    $queuePending    = QueueService::countPending();
    $totalSent       = LogService::countByStatus('sent');
    $totalFailed     = LogService::countByStatus('failed');
    $instancesTotal  = count(InstanceService::getAll());
    $instancesActive = InstanceService::countActive();
    $recentLogs      = LogService::getRecentLogs(5);
    $recentErrors    = LogService::getRecentErrors(3);

    // Status card
    $statusPanel = $isEnabled ? 'panel-success' : 'panel-danger';
    $statusText  = $isEnabled ? '<i class="fa fa-check-circle"></i> Ativo' : '<i class="fa fa-times-circle"></i> Inativo';

    echo '<h2 style="margin-top:0;"><i class="fa fa-tachometer"></i> Dashboard</h2>';

    // Stat cards row
    echo '<div class="row" style="margin-bottom:20px;">';

    $cards = [
        ['label' => 'Status',         'value' => $statusText,          'panel' => $statusPanel,   'link' => $moduleLink . '&action=settings'],
        ['label' => 'Na Fila',        'value' => (int)$queuePending,   'panel' => 'panel-warning', 'link' => $moduleLink . '&action=queue'],
        ['label' => 'Enviadas',       'value' => (int)$totalSent,      'panel' => 'panel-success', 'link' => $moduleLink . '&action=logs'],
        ['label' => 'Com Erro',       'value' => (int)$totalFailed,    'panel' => 'panel-danger',  'link' => $moduleLink . '&action=logs'],
        ['label' => 'Instâncias',     'value' => $instancesActive . '/' . $instancesTotal, 'panel' => 'panel-info', 'link' => $moduleLink . '&action=instances'],
    ];

    foreach ($cards as $card) {
        echo '<div class="col-md-2 col-sm-4">';
        echo '<a href="' . SecurityHelper::e($card['link']) . '" style="text-decoration:none;">';
        echo '<div class="panel ' . $card['panel'] . '" style="text-align:center;">';
        echo '<div class="panel-body" style="padding:15px 10px;">';
        echo '<p style="font-size:22px;font-weight:bold;margin:0 0 4px;">' . $card['value'] . '</p>';
        echo '<p style="font-size:12px;margin:0;opacity:0.85;">' . $card['label'] . '</p>';
        echo '</div></div></a>';
        echo '</div>';
    }

    echo '</div>';

    // Recent sends
    if ($recentLogs) {
        echo '<div class="panel panel-default">';
        echo '<div class="panel-heading"><i class="fa fa-clock-o"></i> Últimos Envios</div>';
        echo '<table class="table table-striped table-hover" style="margin:0;">';
        echo '<thead><tr><th>Evento</th><th>Cliente</th><th>Telefone</th><th>Status</th><th>Enviado em</th></tr></thead><tbody>';
        foreach ($recentLogs as $log) {
            $dName = !empty($log->client_name)
                ? SecurityHelper::e($log->client_name)
                : (!empty($log->client_id) ? '<small style="color:#999;">ID: ' . (int)$log->client_id . '</small>' : '—');
            echo '<tr>';
            echo '<td>' . SecurityHelper::e(Helpers::eventLabel($log->event_name ?? '')) . '</td>';
            echo '<td>' . $dName . '</td>';
            echo '<td><code>' . SecurityHelper::e(PhoneHelper::mask($log->phone ?? '')) . '</code></td>';
            echo '<td>' . Helpers::statusBadge($log->status ?? '') . '</td>';
            echo '<td>' . SecurityHelper::e($log->sent_at ?? $log->created_at ?? '') . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    // Recent errors
    if ($recentErrors) {
        echo '<div class="panel panel-danger">';
        echo '<div class="panel-heading"><i class="fa fa-exclamation-triangle"></i> Últimos Erros</div>';
        echo '<table class="table table-striped table-hover" style="margin:0;">';
        echo '<thead><tr><th>Evento</th><th>Erro</th><th>Data</th></tr></thead><tbody>';
        foreach ($recentErrors as $log) {
            echo '<tr>';
            echo '<td>' . SecurityHelper::e(Helpers::eventLabel($log->event_name ?? '')) . '</td>';
            echo '<td><small>' . SecurityHelper::e(Helpers::truncate($log->error_message ?? '', 100)) . '</small></td>';
            echo '<td>' . SecurityHelper::e($log->created_at ?? '') . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    if (!$recentLogs && !$recentErrors) {
        echo '<div class="alert alert-info"><i class="fa fa-info-circle"></i> Nenhuma mensagem enviada ainda. Configure uma instância e ative o plugin para começar.</div>';
    }

    echo '<p style="margin-top:15px;color:#999;font-size:12px;">';
    $apiUrl = SettingsService::get('api_commercial_url', 'https://whatsapp.notreve.com.br');
    echo 'Notreve WhatsApp API: <a href="' . SecurityHelper::e($apiUrl) . '" target="_blank" rel="noopener">' . SecurityHelper::e($apiUrl) . '</a>';
    echo '</p>';
}

// -------------------------------------------------------
// Settings
// -------------------------------------------------------
function nw_render_settings(string $moduleLink): void
{
    $s = SettingsService::getAll();

    if (!empty($_GET['saved'])) {
        echo '<div class="alert alert-success"><i class="fa fa-check"></i> Configurações salvas com sucesso.</div>';
    }
    if (!empty($_GET['upgrade'])) {
        $upgradeOk  = $_GET['upgrade'] === 'ok';
        $upgradeMsg = SecurityHelper::e(urldecode($_GET['upgrade_msg'] ?? ''));
        $cls        = $upgradeOk ? 'alert-success' : 'alert-warning';
        $icon       = $upgradeOk ? 'fa-check' : 'fa-exclamation-triangle';
        echo '<div class="alert ' . $cls . '"><i class="fa ' . $icon . '"></i> ' . $upgradeMsg . '</div>';
    }

    echo '<h2 style="margin-top:0;"><i class="fa fa-cog"></i> Configurações</h2>';
    echo '<form method="POST" action="' . $moduleLink . '&amp;action=settings" class="form-horizontal">';

    // General
    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>Geral</strong></div>';
    echo '<div class="panel-body">';
    nw_form_select('plugin_enabled', 'Plugin Ativo', $s['plugin_enabled'] ?? '0', ['1' => 'Sim', '0' => 'Não']);
    nw_form_select('debug_mode', 'Modo Debug', $s['debug_mode'] ?? '0', ['1' => 'Sim', '0' => 'Não']);
    nw_form_text('default_country_code', 'DDI padrão (se número não tiver DDI)', $s['default_country_code'] ?? '55', '2', 'ex: 55 para Brasil');
    nw_form_text('log_retention_days', 'Retenção de logs (dias)', $s['log_retention_days'] ?? '90', '3', 'logs mais antigos são removidos automaticamente pelo cron (0 = nunca)');
    echo '</div></div>';

    // Queue
    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>Fila de Envio</strong></div>';
    echo '<div class="panel-body">';
    nw_form_select('queue_enabled', 'Processar fila pelo cron do WHMCS', $s['queue_enabled'] ?? '1', ['1' => 'Sim', '0' => 'Não']);
    nw_form_text('queue_limit_per_run', 'Limite de mensagens por execução', $s['queue_limit_per_run'] ?? '20', '3', 'mensagens processadas por execução do cron (padrão 20; aumente para 50–100 para envios em massa mais rápidos)');
    nw_form_text('queue_sleep_between_messages', 'Intervalo entre envios (segundos)', $s['queue_sleep_between_messages'] ?? '2', '3', 'pausa entre cada envio — reduza para 0 ou 1 para máxima velocidade (risco de bloqueio pela API se muito baixo)');
    nw_form_text('queue_max_attempts', 'Máximo de tentativas', $s['queue_max_attempts'] ?? '3', '3', 'tentativas antes de marcar como falha');
    nw_form_text('queue_retry_delay_minutes', 'Tempo de espera para retry (minutos)', $s['queue_retry_delay_minutes'] ?? '30', '4', 'minutos de espera entre tentativas');
    nw_form_select('queue_use_current_phone_on_send', 'Reenvio usa telefone atual do cliente', $s['queue_use_current_phone_on_send'] ?? '1', ['1' => 'Sim', '0' => 'Não']);
    echo '</div></div>';

    // Phone resolver
    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>Validação de WhatsApp</strong></div>';
    echo '<div class="panel-body">';
    nw_form_select('phone_validation_enabled', 'Validar número no WhatsApp antes de enviar', $s['phone_validation_enabled'] ?? '1', ['1' => 'Sim', '0' => 'Não']);
    nw_form_select('phone_validation_force_every_send', 'Consultar /user/check em todo envio', $s['phone_validation_force_every_send'] ?? '1', ['1' => 'Sim - mais seguro para diagnosticar', '0' => 'Não - usar cache até expirar']);
    nw_form_select('phone_br_ninth_digit_fallback', 'Brasil: testar com/sem nono dígito', $s['phone_br_ninth_digit_fallback'] ?? '1', ['1' => 'Sim', '0' => 'Não']);
    nw_form_text('phone_validation_cache_days', 'Cache da validação (dias)', $s['phone_validation_cache_days'] ?? '30', '3', 'usado somente quando a consulta em todo envio estiver desativada');
    echo '<div class="form-group"><div class="col-sm-offset-4 col-sm-8"><p class="help-block" style="margin-top:0;font-size:12px;">O módulo não altera o telefone principal do WHMCS automaticamente. Ele salva o WhatsApp validado em cache interno e usa esse número no envio.</p></div></div>';
    echo '</div></div>';

    // PDF / Attachments
    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>PDF / Anexos</strong></div>';
    echo '<div class="panel-body">';
    nw_form_select('send_invoice_pdf', 'Enviar PDF da fatura junto com a mensagem', $s['send_invoice_pdf'] ?? '0', ['1' => 'Sim', '0' => 'Não']);
    nw_form_select('send_message_if_pdf_fails', 'Enviar mensagem mesmo se o PDF falhar', $s['send_message_if_pdf_fails'] ?? '1', ['1' => 'Sim', '0' => 'Não']);
    echo '</div></div>';

    // API links
    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>Links da API</strong></div>';
    echo '<div class="panel-body">';
    nw_form_text('api_commercial_url', 'Link comercial da API', $s['api_commercial_url'] ?? 'https://whatsapp.notreve.com.br', '40');
    nw_form_text('api_docs_url', 'Link da documentação da API', $s['api_docs_url'] ?? 'https://whatsapp.notreve.com.br', '40');
    echo '</div></div>';

    // Birthday custom field — dropdown with all client custom fields
    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>Aniversário do Cliente</strong></div>';
    echo '<div class="panel-body">';
    $birthdayOptions = ['' => '— Desativado (não enviar parabéns) —'];
    try {
        $customFields = Capsule::table('tblcustomfields')
            ->where('type', 'client')
            ->orderBy('fieldname')
            ->get(['id', 'fieldname', 'fieldtype']);
        foreach ($customFields as $cf) {
            $birthdayOptions[$cf->id] = '#' . $cf->id . ' — ' . $cf->fieldname . ' (' . $cf->fieldtype . ')';
        }
    } catch (\Throwable $ignored) {}
    nw_form_select('birthday_custom_field_id', 'Campo de data de nascimento', $s['birthday_custom_field_id'] ?? '', $birthdayOptions);
    echo '<div class="form-group"><div class="col-sm-offset-4 col-sm-8"><span class="help-block" style="font-size:12px;">Selecione o campo personalizado do tipo "text" ou "date" que armazena a data de nascimento dos clientes. O plugin aceita formatos DD/MM/YYYY, YYYY-MM-DD, DD/MM ou MM-DD.</span></div></div>';
    echo '</div></div>';

    // Events
    $events = [
        // Financeiro
        'invoice_created'           => 'Fatura Criada',
        'invoice_paid'              => 'Fatura Paga',
        'invoice_payment_reminder'  => 'Lembrete de Vencimento',
        'invoice_overdue'           => 'Fatura Vencida',
        'invoice_cancelled'         => 'Fatura Cancelada',
        'invoice_6_days_late'       => 'Fatura 6 Dias em Atraso (cron)',
        'invoice_15_days_late'      => 'Fatura 15 Dias em Atraso (cron)',
        'add_credit'                => 'Crédito Adicionado',
        // Tickets
        'ticket_opened'             => 'Ticket Aberto',
        'ticket_reply'              => 'Ticket Respondido (Admin)',
        'ticket_user_reply'         => 'Ticket Respondido (Cliente)',
        'ticket_closed'             => 'Ticket Finalizado',
        // Conta / Segurança
        'password_changed'          => 'Senha Alterada',
        'client_created'            => 'Cliente Criado',
        'client_login'              => 'Login Detectado',
        // Pedidos
        'order_created'             => 'Pedido Criado',
        'order_accepted'            => 'Pedido Aprovado',
        'order_pending_3_days'      => 'Pedido Pendente há 3 Dias (cron)',
        // Cotações
        'quote_created'             => 'Cotação Criada',
        'quote_status_change'       => 'Cotação com Status Atualizado',
        // Serviços
        'service_activated'         => 'Serviço Ativado',
        'service_suspended'         => 'Serviço Suspenso',
        'service_unsuspended'       => 'Serviço Reativado',
        'service_terminated'        => 'Serviço Cancelado',
        'service_suspended_45_days' => 'Serviço Suspenso há 45 Dias (cron)',
        'service_check_3_months'    => 'Follow-up 3 Meses Ativo (cron)',
        // Domínios
        'domain_expiring_5_days'    => 'Domínio Expirando em 5 Dias (cron)',
        // Fidelização
        'birthday_client'           => 'Aniversário do Cliente (cron)',
        // Escalada — 3º nível
        'invoice_30_days_late'      => 'Fatura 30 Dias em Atraso — Aviso Final (cron)',
        // Acesso e segurança
        'autologin_link'            => 'Link de Acesso Seguro (SecureAutoLogin)',
        'phone_verification'        => 'Verificação de Número WhatsApp',
    ];

    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>Eventos</strong> <small>— controla quais eventos disparam notificações</small></div>';
    echo '<table class="table table-striped table-hover" style="margin:0;">';
    echo '<thead><tr><th>Evento</th><th style="width:120px;">Notificar</th></tr></thead><tbody>';
    foreach ($events as $key => $label) {
        $val = ($s['event_' . $key] ?? '1') == '1';
        echo '<tr><td>' . SecurityHelper::e($label) . '</td><td>';
        echo '<select name="event_' . $key . '" class="form-control input-sm">';
        echo '<option value="1"' . ($val ? ' selected' : '') . '>Sim</option>';
        echo '<option value="0"' . (!$val ? ' selected' : '') . '>Não</option>';
        echo '</select></td></tr>';
    }
    echo '</tbody></table></div>';

    echo '<div class="form-group"><div class="col-sm-offset-3 col-sm-9">';
    echo '<button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Salvar Configurações</button>';
    echo '</div></div>';
    echo '</form>';

    // Maintenance
    echo '<div class="panel panel-default" style="margin-top:20px;">';
    echo '<div class="panel-heading"><strong><i class="fa fa-refresh"></i> Atualização do Sistema</strong></div>';
    echo '<div class="panel-body">';
    echo '<p style="margin:0 0 10px;color:#666;">Aplica migrações de banco de dados e verifica os templates padrão. Execute sempre que atualizar os arquivos do plugin.</p>';
    echo '<form method="POST" action="' . $moduleLink . '&amp;action=upgrade_db">';
    echo '<button type="submit" class="btn btn-default"><i class="fa fa-upload"></i> Aplicar Atualizações</button>';
    echo '</form>';
    echo '</div></div>';
}

function nw_form_select(string $name, string $label, $current, array $options): void
{
    echo '<div class="form-group">';
    echo '<label class="col-sm-4 control-label">' . SecurityHelper::e($label) . '</label>';
    echo '<div class="col-sm-4"><select name="' . $name . '" class="form-control">';
    foreach ($options as $val => $text) {
        $sel = ((string)$current === (string)$val) ? ' selected' : '';
        echo '<option value="' . SecurityHelper::e((string)$val) . '"' . $sel . '>' . SecurityHelper::e($text) . '</option>';
    }
    echo '</select></div></div>';
}

function nw_form_text(string $name, string $label, string $value, string $size = '20', string $help = ''): void
{
    echo '<div class="form-group">';
    echo '<label class="col-sm-4 control-label">' . SecurityHelper::e($label) . '</label>';
    echo '<div class="col-sm-' . $size . '">';
    echo '<input type="text" name="' . $name . '" value="' . SecurityHelper::e($value) . '" class="form-control">';
    if ($help) echo '<span class="help-block" style="margin-top:3px;font-size:12px;">' . SecurityHelper::e($help) . '</span>';
    echo '</div></div>';
}

function nw_render_phone_debug($phone, $payload = null): string
{
    $html = '<code>' . SecurityHelper::e(PhoneHelper::mask((string)$phone)) . '</code>';

    if (!empty($payload)) {
        $decoded = @json_decode((string)$payload, true);
        if (is_array($decoded) && !empty($decoded['_phone_resolver'])) {
            $resolver = $decoded['_phone_resolver'];
            $original = isset($resolver['phone_original_before_resolve'])
                ? PhoneHelper::mask((string)$resolver['phone_original_before_resolve'])
                : '';
            $rule = isset($resolver['phone_rule_used']) ? (string)$resolver['phone_rule_used'] : '';

            if ($original !== '' && $original !== PhoneHelper::mask((string)$phone)) {
                $html .= '<br><small style="color:#777;">orig: ' . SecurityHelper::e($original) . '</small>';
            }
            if ($rule !== '') {
                $labels = [
                    'original' => 'original validado',
                    'br_without_ninth_digit' => 'sem 9 BR',
                    'br_with_ninth_digit' => 'com 9 BR',
                    'alternate_candidate' => 'variação validada',
                    'cache' => 'cache',
                ];
                $html .= '<br><small style="color:#777;">regra: ' . SecurityHelper::e($labels[$rule] ?? $rule) . '</small>';
            }
        }
    }

    return $html;
}

function nw_post_settings(string $moduleLink): void
{
    $keys = [
        'plugin_enabled', 'debug_mode', 'queue_enabled',
        'queue_limit_per_run', 'queue_sleep_between_messages',
        'queue_max_attempts', 'queue_retry_delay_minutes',
        'queue_use_current_phone_on_send',
        'phone_validation_enabled', 'phone_validation_force_every_send', 'phone_br_ninth_digit_fallback', 'phone_validation_cache_days',
        'send_invoice_pdf', 'send_message_if_pdf_fails',
        'default_country_code', 'log_retention_days',
        'api_commercial_url', 'api_docs_url',
        'birthday_custom_field_id',
    ];
    $events = [
        'invoice_created', 'invoice_paid', 'invoice_payment_reminder', 'invoice_overdue', 'invoice_cancelled',
        'invoice_6_days_late', 'invoice_15_days_late', 'add_credit',
        'ticket_opened', 'ticket_reply', 'ticket_user_reply', 'ticket_closed',
        'password_changed', 'client_created', 'client_login',
        'order_created', 'order_accepted', 'order_pending_3_days',
        'quote_created', 'quote_status_change',
        'service_activated', 'service_suspended', 'service_unsuspended', 'service_terminated',
        'service_suspended_45_days', 'service_check_3_months',
        'domain_expiring_5_days',
        'birthday_client',
        'invoice_30_days_late',
        'autologin_link',
        'phone_verification',
    ];

    $data = [];
    foreach ($keys as $key) {
        $data[$key] = SecurityHelper::sanitize($_POST[$key] ?? '');
    }
    foreach ($events as $event) {
        $data['event_' . $event] = ($_POST['event_' . $event] ?? '0') === '1' ? '1' : '0';
    }

    SettingsService::setMany($data);
    header('Location: ' . $moduleLink . '&action=settings&saved=1');
    exit;
}

function nw_post_upgrade_db(string $moduleLink): void
{
    $errors = [];
    $done   = [];

    // Run schema migration and capture any errors via debug log intercept
    try {
        Installer::ensureSchema();
        $done[] = 'Estrutura do banco atualizada.';
    } catch (\Throwable $e) {
        $errors[] = 'ensureSchema: ' . $e->getMessage();
    }

    try {
        Installer::ensureDefaultTemplates();
        $done[] = 'Templates padrão verificados.';
    } catch (\Throwable $e) {
        $errors[] = 'ensureDefaultTemplates: ' . $e->getMessage();
    }

    $status = empty($errors) ? 'ok' : 'warn';
    $msg    = implode(' | ', array_merge($done, $errors));
    header('Location: ' . $moduleLink . '&action=settings&upgrade=' . $status . '&upgrade_msg=' . urlencode($msg));
    exit;
}

// -------------------------------------------------------
// Instances
// -------------------------------------------------------
function nw_render_instances(string $moduleLink): void
{
    $subaction = isset($_GET['subaction']) ? SecurityHelper::sanitize($_GET['subaction']) : 'list';
    $editId    = isset($_GET['id']) ? (int)$_GET['id'] : 0;

    echo '<h2 style="margin-top:0;"><i class="fa fa-plug"></i> Instâncias / Conexões</h2>';

    if (!empty($_GET['saved'])) {
        echo '<div class="alert alert-success"><i class="fa fa-check"></i> Instância salva com sucesso.</div>';
    }
    if (isset($_GET['test_ok'])) {
        $testOk  = (string)$_GET['test_ok'] === '1';
        $testMsg = SecurityHelper::sanitize($_GET['test_msg'] ?? '');
        $testId  = (int)($_GET['test_id'] ?? 0);
        if ($testOk) {
            echo '<div class="alert alert-success"><i class="fa fa-check-circle"></i> Instância #' . $testId . ': <strong>' . SecurityHelper::e($testMsg) . '</strong></div>';
        } else {
            echo '<div class="alert alert-danger"><i class="fa fa-times-circle"></i> Instância #' . $testId . ': <strong>' . SecurityHelper::e($testMsg) . '</strong></div>';
        }
    }

    if ($subaction === 'edit' || $subaction === 'new') {
        $inst = $editId ? InstanceService::getById($editId) : null;
        $title = $editId ? 'Editar Instância' : 'Nova Instância';

        echo '<div class="panel panel-default">';
        echo '<div class="panel-heading"><strong>' . $title . '</strong></div>';
        echo '<div class="panel-body">';
        echo '<form method="POST" action="' . $moduleLink . '&amp;action=instances" class="form-horizontal">';
        echo '<input type="hidden" name="subaction" value="save">';
        echo '<input type="hidden" name="id" value="' . $editId . '">';

        $fields = [
            ['name' => 'name',          'label' => 'Nome da instância',                  'type' => 'text',     'default' => ''],
            ['name' => 'api_base_url',  'label' => 'URL base da API',                    'type' => 'text',     'default' => '', 'help' => 'Ex: https://seuservidor.dominio.com'],
            ['name' => 'api_token',     'label' => 'Token / API Key',                    'type' => 'password', 'default' => ''],
            ['name' => 'instance_id',   'label' => 'ID da Instância (referência interna)', 'type' => 'text',   'default' => ''],
            ['name' => 'sender_number', 'label' => 'Número remetente',                   'type' => 'text',     'default' => '', 'help' => 'Com DDI, sem + (ex: 5527999999999)'],
            ['name' => 'enabled',       'label' => 'Ativa',                               'type' => 'bool',    'default' => '1'],
            ['name' => 'priority',      'label' => 'Prioridade',                          'type' => 'text',    'default' => '10', 'help' => 'Menor número = maior prioridade'],
            ['name' => 'weight',        'label' => 'Peso (balanceamento)',                'type' => 'text',    'default' => '1'],
            ['name' => 'minute_limit',  'label' => 'Limite por minuto (0 = ilimitado)',   'type' => 'text',    'default' => '0'],
            ['name' => 'daily_limit',   'label' => 'Limite diário (0 = ilimitado)',       'type' => 'text',    'default' => '0'],
            ['name' => 'allowed_events','label' => 'Eventos permitidos',                  'type' => 'text',    'default' => '', 'help' => 'Separados por vírgula. Vazio = todos os eventos.'],
        ];

        foreach ($fields as $f) {
            $val = $inst ? ($inst->{$f['name']} ?? $f['default']) : $f['default'];
            echo '<div class="form-group">';
            echo '<label class="col-sm-4 control-label">' . SecurityHelper::e($f['label']) . '</label>';
            echo '<div class="col-sm-5">';
            if ($f['type'] === 'bool') {
                echo '<select name="' . $f['name'] . '" class="form-control">';
                echo '<option value="1"' . ($val == '1' ? ' selected' : '') . '>Sim</option>';
                echo '<option value="0"' . ($val != '1' ? ' selected' : '') . '>Não</option>';
                echo '</select>';
            } elseif ($f['type'] === 'password') {
                echo '<input type="password" name="' . $f['name'] . '" value="" class="form-control" autocomplete="new-password"'
                    . ($inst ? ' placeholder="Deixe em branco para manter o token atual"' : '') . '>';
            } else {
                echo '<input type="text" name="' . $f['name'] . '" value="' . SecurityHelper::e((string)$val) . '" class="form-control">';
            }
            if (!empty($f['help'])) {
                echo '<span class="help-block" style="font-size:12px;">' . SecurityHelper::e($f['help']) . '</span>';
            }
            echo '</div></div>';
        }

        echo '<div class="form-group"><div class="col-sm-offset-4 col-sm-8">';
        echo '<button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Salvar Instância</button> ';
        echo '<a href="' . $moduleLink . '&amp;action=instances" class="btn btn-default">Cancelar</a>';
        echo '</div></div>';
        echo '</form></div></div>';
        return;
    }

    // List
    $instances = InstanceService::getAll();
    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading" style="display:flex;justify-content:space-between;align-items:center;">';
    echo '<span>Conexões cadastradas</span>';
    echo '<a href="' . $moduleLink . '&amp;action=instances&amp;subaction=new" class="btn btn-primary btn-sm"><i class="fa fa-plus"></i> Nova Instância</a>';
    echo '</div>';

    if (empty($instances)) {
        echo '<div class="panel-body"><div class="alert alert-info" style="margin:0;"><i class="fa fa-info-circle"></i> Nenhuma instância cadastrada. Clique em <strong>Nova Instância</strong> para começar.</div></div>';
    } else {
        echo '<table class="table table-striped table-hover" style="margin:0;">';
        echo '<thead><tr><th>Nome</th><th>URL</th><th>Status</th><th>Ativa</th><th>Prioridade</th><th style="width:150px;">Ações</th></tr></thead><tbody>';
        foreach ($instances as $inst) {
            $instStatus = $inst->status ?? 'unknown';
            if ($instStatus === 'connected') {
                $statusBadge = '<span class="label label-success">Conectado</span>';
            } elseif ($instStatus === 'error') {
                $statusBadge = '<span class="label label-danger">Erro</span>';
            } else {
                $statusBadge = '<span class="label label-default">Desconhecido</span>';
            }
            echo '<tr>';
            echo '<td><strong>' . SecurityHelper::e($inst->name) . '</strong></td>';
            echo '<td><small><code>' . SecurityHelper::e(Helpers::truncate($inst->api_base_url ?? '', 45)) . '</code></small></td>';
            echo '<td>' . $statusBadge . '</td>';
            echo '<td>' . ($inst->enabled ? '<span class="label label-success">Sim</span>' : '<span class="label label-default">Não</span>') . '</td>';
            echo '<td>' . (int)$inst->priority . '</td>';
            echo '<td style="white-space:nowrap;">';
            echo '<a href="' . $moduleLink . '&amp;action=instances&amp;subaction=test_connection&amp;id=' . (int)$inst->id . '" class="btn btn-info btn-xs" title="Testar Conexão"><i class="fa fa-plug"></i></a> ';
            echo '<a href="' . $moduleLink . '&amp;action=instances&amp;subaction=edit&amp;id=' . (int)$inst->id . '" class="btn btn-default btn-xs"><i class="fa fa-pencil"></i></a> ';
            echo '<a href="' . $moduleLink . '&amp;action=instances&amp;subaction=delete&amp;id=' . (int)$inst->id . '" class="btn btn-danger btn-xs" onclick="return confirm(\'Excluir esta instância?\')" title="Excluir"><i class="fa fa-trash"></i></a>';
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div>';
}

function nw_post_instances(string $moduleLink): void
{
    $subaction = SecurityHelper::sanitize($_POST['subaction'] ?? '');
    $id        = (int)($_POST['id'] ?? 0);

    if ($subaction === 'save') {
        $data = [
            'name'           => SecurityHelper::sanitize($_POST['name'] ?? ''),
            'api_base_url'   => SecurityHelper::sanitize($_POST['api_base_url'] ?? ''),
            'instance_id'    => SecurityHelper::sanitize($_POST['instance_id'] ?? ''),
            'sender_number'  => SecurityHelper::sanitize($_POST['sender_number'] ?? ''),
            'enabled'        => ($_POST['enabled'] ?? '0') === '1' ? 1 : 0,
            'priority'       => SecurityHelper::intVal($_POST['priority'] ?? 10, 10),
            'weight'         => SecurityHelper::intVal($_POST['weight'] ?? 1, 1),
            'minute_limit'   => SecurityHelper::intVal($_POST['minute_limit'] ?? 0, 0),
            'daily_limit'    => SecurityHelper::intVal($_POST['daily_limit'] ?? 0, 0),
            'allowed_events' => SecurityHelper::sanitize($_POST['allowed_events'] ?? ''),
        ];
        $newToken = trim($_POST['api_token'] ?? '');

        if ($id > 0) {
            if ($newToken !== '') $data['api_token'] = $newToken;
            InstanceService::update($id, $data);
        } else {
            $data['api_token'] = $newToken;
            InstanceService::create($data);
        }
    }

    header('Location: ' . $moduleLink . '&action=instances&saved=1');
    exit;
}

// -------------------------------------------------------
// Templates
// -------------------------------------------------------
function nw_render_templates(string $moduleLink): void
{
    $subaction = isset($_GET['subaction']) ? SecurityHelper::sanitize($_GET['subaction']) : 'list';
    $editId    = isset($_GET['id']) ? (int)$_GET['id'] : 0;

    echo '<h2 style="margin-top:0;"><i class="fa fa-envelope-o"></i> Templates de Mensagens</h2>';

    if (!empty($_GET['saved'])) {
        echo '<div class="alert alert-success"><i class="fa fa-check"></i> Template salvo com sucesso.</div>';
    }

    if ($subaction === 'edit' && $editId) {
        $tpl = Capsule::table('mod_notreve_whatsapp_templates')->where('id', $editId)->first();
        if (!$tpl) {
            echo '<div class="alert alert-danger">Template não encontrado.</div>';
            return;
        }

        $instances = InstanceService::getAll();
        $variables = TemplateParser::getVariableList();

        echo '<div class="panel panel-info">';
        echo '<div class="panel-heading"><strong>Editar: ' . SecurityHelper::e(Helpers::eventLabel($tpl->event_name)) . '</strong></div>';
        echo '<div class="panel-body">';
        echo '<p><strong>Variáveis disponíveis:</strong><br>';
        foreach ($variables as $v) {
            echo '<code style="margin:2px 3px;display:inline-block;">{' . $v . '}</code>';
        }
        echo '</p></div></div>';

        echo '<form method="POST" action="' . $moduleLink . '&amp;action=templates" class="form-horizontal">';
        echo '<input type="hidden" name="subaction" value="save">';
        echo '<input type="hidden" name="id" value="' . $editId . '">';

        echo '<div class="panel panel-default"><div class="panel-body">';
        nw_form_select('enabled', 'Template ativo', $tpl->enabled ? '1' : '0', ['1' => 'Sim', '0' => 'Não']);
        nw_form_select('send_attachment', 'Enviar anexo (PDF)', $tpl->send_attachment ? '1' : '0', ['1' => 'Sim', '0' => 'Não']);

        // Preferred instance select
        echo '<div class="form-group">';
        echo '<label class="col-sm-4 control-label">Instância preferencial</label>';
        echo '<div class="col-sm-4"><select name="preferred_instance_id" class="form-control">';
        echo '<option value="">Automático (balanceamento)</option>';
        foreach ($instances as $inst) {
            $sel = ($tpl->preferred_instance_id == $inst->id) ? ' selected' : '';
            echo '<option value="' . (int)$inst->id . '"' . $sel . '>' . SecurityHelper::e($inst->name) . '</option>';
        }
        echo '</select></div></div>';

        // Message textarea
        echo '<div class="form-group">';
        echo '<label class="col-sm-4 control-label">Mensagem</label>';
        echo '<div class="col-sm-7">';
        echo '<textarea name="message" rows="10" class="form-control" style="font-family:monospace;">';
        echo SecurityHelper::e(stripslashes($tpl->message));
        echo '</textarea>';
        echo '<span class="help-block">Use \\n para quebrar linhas. Emojis são suportados.</span>';
        echo '</div></div>';

        echo '</div></div>';

        echo '<div class="form-group"><div class="col-sm-offset-4 col-sm-8">';
        echo '<button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Salvar Template</button> ';
        echo '<a href="' . $moduleLink . '&amp;action=templates" class="btn btn-default">Cancelar</a>';
        echo '</div></div>';
        echo '</form>';

        // Preview
        $preview = TemplateParser::preview(stripslashes($tpl->message ?? ''));
        echo '<div class="panel panel-default" style="margin-top:20px;">';
        echo '<div class="panel-heading"><i class="fa fa-eye"></i> Pré-visualização</div>';
        echo '<div class="panel-body" style="background:#f9f9f9;white-space:pre-wrap;font-family:monospace;font-size:13px;">';
        echo SecurityHelper::e($preview);
        echo '</div></div>';
        return;
    }

    // List
    $templates = Capsule::table('mod_notreve_whatsapp_templates')->orderBy('event_name')->get()->toArray();
    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading">Todos os templates</div>';
    echo '<table class="table table-striped table-hover" style="margin:0;">';
    echo '<thead><tr><th>Evento</th><th style="width:80px;">Ativo</th><th style="width:80px;">Anexo</th><th style="width:80px;">Ações</th></tr></thead><tbody>';
    foreach ($templates as $tpl) {
        $activeBadge  = $tpl->enabled      ? '<span class="label label-success"><i class="fa fa-check"></i></span>' : '<span class="label label-default"><i class="fa fa-times"></i></span>';
        $attachBadge  = $tpl->send_attachment ? '<span class="label label-info"><i class="fa fa-paperclip"></i></span>' : '<span class="label label-default"><i class="fa fa-times"></i></span>';
        echo '<tr>';
        echo '<td>' . SecurityHelper::e(Helpers::eventLabel($tpl->event_name)) . '</td>';
        echo '<td>' . $activeBadge . '</td>';
        echo '<td>' . $attachBadge . '</td>';
        echo '<td><a href="' . $moduleLink . '&amp;action=templates&amp;subaction=edit&amp;id=' . (int)$tpl->id . '" class="btn btn-default btn-xs"><i class="fa fa-pencil"></i> Editar</a></td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

function nw_post_templates(string $moduleLink): void
{
    $subaction = SecurityHelper::sanitize($_POST['subaction'] ?? '');
    $id        = (int)($_POST['id'] ?? 0);

    if ($subaction === 'save' && $id > 0) {
        Capsule::table('mod_notreve_whatsapp_templates')->where('id', $id)->update([
            'enabled'               => ($_POST['enabled'] ?? '0') === '1' ? 1 : 0,
            'send_attachment'       => ($_POST['send_attachment'] ?? '0') === '1' ? 1 : 0,
            'preferred_instance_id' => !empty($_POST['preferred_instance_id']) ? (int)$_POST['preferred_instance_id'] : null,
            'message'               => $_POST['message'] ?? '',
            'updated_at'            => date('Y-m-d H:i:s'),
        ]);
    }

    header('Location: ' . $moduleLink . '&action=templates&saved=1');
    exit;
}

// -------------------------------------------------------
// Pagination helper
// -------------------------------------------------------
function nw_render_pagination(string $moduleLink, string $action, array $filters, int $page, int $total, int $perPage): void
{
    $totalPages = max(1, (int)ceil($total / $perPage));
    if ($totalPages <= 1) {
        return;
    }

    $qs = '';
    foreach ($filters as $k => $v) {
        if ($v !== '') {
            $qs .= '&amp;' . htmlspecialchars(urlencode($k), ENT_QUOTES) . '=' . htmlspecialchars(urlencode($v), ENT_QUOTES);
        }
    }

    $base = $moduleLink . '&amp;action=' . $action . $qs . '&amp;page=';

    echo '<div style="display:flex;justify-content:space-between;align-items:center;padding:10px 15px;background:#fafafa;border-top:1px solid #ddd;">';
    echo '<small class="text-muted">Página <strong>' . $page . '</strong> de <strong>' . $totalPages . '</strong></small>';
    echo '<div>';
    if ($page > 1) {
        echo '<a href="' . $base . ($page - 1) . '" class="btn btn-default btn-sm"><i class="fa fa-chevron-left"></i> Anterior</a> ';
    }
    if ($page < $totalPages) {
        echo '<a href="' . $base . ($page + 1) . '" class="btn btn-default btn-sm">Próxima <i class="fa fa-chevron-right"></i></a>';
    }
    echo '</div></div>';
}

// -------------------------------------------------------
// Queue
// -------------------------------------------------------
function nw_render_queue(string $moduleLink): void
{
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $filter = ['status' => $_GET['status'] ?? ''];
    $result = QueueService::getList($filter, $page, 25);

    echo '<h2 style="margin-top:0;"><i class="fa fa-list-ol"></i> Fila de Mensagens</h2>';

    // Send-now feedback alert
    if (isset($_GET['send_ok'])) {
        $sendOk  = $_GET['send_ok'] === '1';
        $sendMsg = SecurityHelper::e(urldecode($_GET['send_msg'] ?? ''));
        if ($sendOk) {
            echo '<div class="alert alert-success"><i class="fa fa-check-circle"></i> ' . $sendMsg . '</div>';
        } else {
            echo '<div class="alert alert-danger"><i class="fa fa-times-circle"></i> Falha no envio imediato: <strong>' . $sendMsg . '</strong></div>';
        }
    }

    // Filter bar
    echo '<div class="panel panel-default">';
    echo '<div class="panel-body" style="padding:10px 15px;">';
    echo '<form method="GET" action="' . $moduleLink . '" class="form-inline">';
    echo '<input type="hidden" name="module" value="notreve_whatsapp">';
    echo '<input type="hidden" name="action" value="queue">';
    echo '<div class="form-group">';
    echo '<label style="margin-right:8px;">Status</label>';
    echo '<select name="status" class="form-control input-sm" style="width:160px;">';
    echo '<option value="">Todos</option>';
    foreach (['pending' => 'Pendente', 'processing' => 'Processando', 'sent' => 'Enviado', 'failed' => 'Falhou', 'cancelled' => 'Cancelado', 'waiting_retry' => 'Aguardando retry'] as $v => $l) {
        $sel = ($filter['status'] === $v) ? ' selected' : '';
        echo '<option value="' . $v . '"' . $sel . '>' . $l . '</option>';
    }
    echo '</select></div> ';
    echo '<button type="submit" class="btn btn-default btn-sm"><i class="fa fa-filter"></i> Filtrar</button>';
    echo '</form></div></div>';

    // Bulk actions
    echo '<div class="panel panel-default" style="margin-bottom:10px;">';
    echo '<div class="panel-body" style="padding:8px 15px; display:flex; gap:8px; align-items:center;">';
    echo '<strong style="margin-right:8px;">Ações em massa:</strong>';
    echo '<a href="' . $moduleLink . '&amp;action=queue&amp;subaction=requeue_bulk&amp;status=failed" class="btn btn-warning btn-sm" title="Recoloca na fila itens que esgotaram todas as tentativas" onclick="return confirm(\'Retentar todos os itens com falha?\')"><i class="fa fa-refresh"></i> Retentar com falha</a>';
    echo '<a href="' . $moduleLink . '&amp;action=queue&amp;subaction=requeue_bulk&amp;status=waiting_retry" class="btn btn-default btn-sm" title="Ignora o delay e tenta imediatamente itens aguardando retry" onclick="return confirm(\'Forçar envio imediato dos itens aguardando retry?\')"><i class="fa fa-forward"></i> Antecipar retries</a>';
    echo '<a href="' . $moduleLink . '&amp;action=queue&amp;subaction=cancel_bulk&amp;status=pending" class="btn btn-danger btn-sm" onclick="return confirm(\'Cancelar todos os itens pendentes? Esta ação não pode ser desfeita.\')"><i class="fa fa-ban"></i> Cancelar todos pendentes</a>';
    echo '</div></div>';

    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading">Total: <strong>' . (int)$result['total'] . '</strong> itens</div>';
    echo '<table class="table table-striped table-hover" style="margin:0;">';
    echo '<thead><tr><th>#</th><th>Evento</th><th>Cliente</th><th>Telefone</th><th>Status</th><th>Tentativas</th><th>Agendado</th><th>Criado</th><th>Ações</th></tr></thead><tbody>';

    foreach ($result['rows'] as $item) {
        $displayName = !empty($item->client_name)
            ? SecurityHelper::e($item->client_name)
            : (!empty($item->client_id) ? '<small style="color:#999;">ID: ' . (int)$item->client_id . '</small>' : '<small style="color:#ccc;">—</small>');
        echo '<tr>';
        echo '<td><small>' . (int)$item->id . '</small></td>';
        echo '<td>' . SecurityHelper::e(Helpers::eventLabel($item->event_name ?? '')) . '</td>';
        echo '<td>' . $displayName . '</td>';
        echo '<td>' . nw_render_phone_debug($item->phone ?? '', $item->payload ?? null) . '</td>';
        echo '<td>' . Helpers::statusBadge($item->status ?? '') . '</td>';
        echo '<td><small>' . (int)$item->attempts . '/' . (int)$item->max_attempts . '</small></td>';
        echo '<td><small>' . SecurityHelper::e($item->scheduled_at ?? '—') . '</small></td>';
        echo '<td><small>' . SecurityHelper::e($item->created_at ?? '') . '</small></td>';
        $canAct = in_array($item->status ?? '', ['pending', 'waiting_retry', 'failed'], true);
        echo '<td style="white-space:nowrap;">';
        if ($canAct) {
            echo '<a href="' . $moduleLink . '&amp;action=queue&amp;subaction=send_now&amp;id=' . (int)$item->id . '" class="btn btn-success btn-xs" title="Enviar agora (imediato, sem esperar o cron)" onclick="return confirm(\'Enviar esta mensagem agora?\')"><i class="fa fa-bolt"></i></a> ';
        }
        echo '<a href="' . $moduleLink . '&amp;action=queue&amp;subaction=requeue&amp;id=' . (int)$item->id . '" class="btn btn-info btn-xs" title="Reprocessar: reseta para pendente e aguarda próxima execução do cron"><i class="fa fa-refresh"></i></a> ';
        echo '<a href="' . $moduleLink . '&amp;action=queue&amp;subaction=cancel&amp;id=' . (int)$item->id . '" class="btn btn-warning btn-xs" title="Cancelar"><i class="fa fa-ban"></i></a> ';
        echo '<a href="' . $moduleLink . '&amp;action=queue&amp;subaction=delete&amp;id=' . (int)$item->id . '" class="btn btn-danger btn-xs" title="Remover" onclick="return confirm(\'Remover este item?\')"><i class="fa fa-trash"></i></a>';
        echo '</td></tr>';
    }

    if (empty($result['rows'])) {
        echo '<tr><td colspan="9" class="text-center" style="padding:20px;color:#999;"><i class="fa fa-inbox"></i> Nenhum item encontrado.</td></tr>';
    }

    echo '</tbody></table>';
    nw_render_pagination($moduleLink, 'queue', $filter, $page, (int)$result['total'], 25);
    echo '</div>';
}

function nw_post_queue(string $moduleLink): void
{
    header('Location: ' . $moduleLink . '&action=queue');
    exit;
}

// -------------------------------------------------------
// Logs
// -------------------------------------------------------
function nw_render_logs(string $moduleLink): void
{
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $filters = [
        'status'     => $_GET['status'] ?? '',
        'event_name' => $_GET['event_name'] ?? '',
        'date_from'  => $_GET['date_from'] ?? '',
        'date_to'    => $_GET['date_to'] ?? '',
    ];
    $result = LogService::getLogs($filters, $page, 25);

    echo '<h2 style="margin-top:0;"><i class="fa fa-history"></i> Logs de Envio</h2>';

    // Filter bar
    echo '<div class="panel panel-default"><div class="panel-body" style="padding:10px 15px;">';
    echo '<form method="GET" action="' . $moduleLink . '" class="form-inline">';
    echo '<input type="hidden" name="module" value="notreve_whatsapp">';
    echo '<input type="hidden" name="action" value="logs">';
    echo '<div class="form-group" style="margin-right:8px;">';
    echo '<label style="margin-right:5px;">Status</label>';
    echo '<select name="status" class="form-control input-sm">';
    echo '<option value="">Todos</option>';
    foreach (['sent' => 'Enviado', 'failed' => 'Falhou', 'valid' => 'Validação OK', 'invalid' => 'Validação Inválida'] as $v => $l) {
        echo '<option value="' . $v . '"' . ($filters['status'] === $v ? ' selected' : '') . '>' . $l . '</option>';
    }
    echo '</select></div>';
    echo '<div class="form-group" style="margin-right:8px;">';
    echo '<label style="margin-right:5px;">De</label>';
    echo '<input type="date" name="date_from" value="' . SecurityHelper::e($filters['date_from']) . '" class="form-control input-sm">';
    echo '</div>';
    echo '<div class="form-group" style="margin-right:8px;">';
    echo '<label style="margin-right:5px;">Até</label>';
    echo '<input type="date" name="date_to" value="' . SecurityHelper::e($filters['date_to']) . '" class="form-control input-sm">';
    echo '</div>';
    echo '<button type="submit" class="btn btn-default btn-sm"><i class="fa fa-filter"></i> Filtrar</button>';
    echo '</form></div></div>';

    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading">Total: <strong>' . (int)$result['total'] . '</strong> registros</div>';
    echo '<table class="table table-striped table-hover" style="margin:0;font-size:13px;">';
    echo '<thead><tr><th>#</th><th>Evento</th><th>Cliente</th><th>Telefone</th><th>Status</th><th>HTTP</th><th>ID WhatsApp</th><th>Enviado em</th></tr></thead><tbody>';

    foreach ($result['rows'] as $log) {
        $hasError    = !empty($log->error_message);
        $hasResponse = !empty($log->response_body);
        $rowDetail   = $hasError || $hasResponse;
        $detailId    = 'log-detail-' . (int)$log->id;

        echo '<tr' . ($rowDetail ? ' style="cursor:pointer;" data-toggle="collapse" data-target="#' . $detailId . '"' : '') . '>';
        echo '<td><small>' . (int)$log->id . '</small></td>';
        echo '<td>' . SecurityHelper::e(Helpers::eventLabel($log->event_name ?? '')) . '</td>';

        // Client name with fallback to client_id
        $displayName = !empty($log->client_name)
            ? SecurityHelper::e($log->client_name)
            : (!empty($log->client_id) ? '<small style="color:#999;">ID: ' . (int)$log->client_id . '</small>' : '<small style="color:#ccc;">—</small>');
        echo '<td>' . $displayName . '</td>';

        echo '<td><code>' . SecurityHelper::e(PhoneHelper::mask($log->phone ?? '')) . '</code></td>';
        echo '<td>' . Helpers::statusBadge($log->status ?? '') . '</td>';
        echo '<td><small>' . (int)$log->http_code . '</small></td>';

        // WhatsApp message ID
        if (!empty($log->whatsapp_message_id)) {
            $mid = SecurityHelper::e($log->whatsapp_message_id);
            echo '<td><code style="font-size:10px;" title="' . $mid . '">' . (strlen($log->whatsapp_message_id) > 16 ? substr($log->whatsapp_message_id, 0, 16) . '…' : $mid) . '</code></td>';
        } else {
            echo '<td><small style="color:#ccc;">—</small></td>';
        }

        echo '<td><small>' . SecurityHelper::e($log->sent_at ?? $log->created_at ?? '') . '</small></td>';
        echo '</tr>';

        // Expandable detail row
        if ($rowDetail) {
            echo '<tr class="collapse" id="' . $detailId . '"><td colspan="8" style="background:#fafafa;padding:10px 15px;">';
            if ($hasError) {
                echo '<p style="color:#c00;margin:0 0 6px;"><strong>Erro:</strong> ' . SecurityHelper::e($log->error_message) . '</p>';
            }
            if ($hasResponse) {
                echo '<pre style="max-height:150px;overflow:auto;font-size:11px;background:#f5f5f5;padding:8px;margin:0;border:1px solid #ddd;">' . SecurityHelper::e($log->response_body) . '</pre>';
            }
            echo '</td></tr>';
        }
    }

    if (empty($result['rows'])) {
        echo '<tr><td colspan="8" class="text-center" style="padding:20px;color:#999;"><i class="fa fa-inbox"></i> Nenhum log encontrado.</td></tr>';
    }

    echo '</tbody></table>';
    nw_render_pagination($moduleLink, 'logs', $filters, $page, (int)$result['total'], 25);
    echo '</div>';
}

// -------------------------------------------------------
// Test send
// -------------------------------------------------------
function nw_render_test(string $moduleLink): void
{
    $instances = InstanceService::getEnabled();

    echo '<h2 style="margin-top:0;"><i class="fa fa-paper-plane-o"></i> Teste de Envio</h2>';

    if (empty($instances)) {
        echo '<div class="alert alert-warning"><i class="fa fa-exclamation-triangle"></i> Nenhuma instância ativa encontrada. <a href="' . $moduleLink . '&amp;action=instances">Cadastre uma instância</a> antes de testar.</div>';
        return;
    }

    echo '<div class="row"><div class="col-md-7">';
    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>Enviar mensagem de teste</strong></div>';
    echo '<div class="panel-body">';
    echo '<form method="POST" action="' . $moduleLink . '&amp;action=test" class="form-horizontal">';

    echo '<div class="form-group">';
    echo '<label class="col-sm-4 control-label">Instância</label>';
    echo '<div class="col-sm-7"><select name="instance_id" class="form-control">';
    echo '<option value="">Selecione a instância...</option>';
    foreach ($instances as $inst) {
        echo '<option value="' . (int)$inst->id . '">' . SecurityHelper::e($inst->name) . '</option>';
    }
    echo '</select></div></div>';

    echo '<div class="form-group">';
    echo '<label class="col-sm-4 control-label">Telefone</label>';
    echo '<div class="col-sm-7"><input type="text" name="phone" class="form-control" placeholder="5527999999999">';
    echo '<span class="help-block">Com DDI, sem + ou espaços.</span></div></div>';

    echo '<div class="form-group">';
    echo '<label class="col-sm-4 control-label">Mensagem</label>';
    echo '<div class="col-sm-7"><textarea name="message" rows="5" class="form-control" placeholder="Digite sua mensagem de teste..."></textarea></div></div>';

    echo '<div class="form-group"><div class="col-sm-offset-4 col-sm-8">';
    echo '<button type="submit" class="btn btn-primary"><i class="fa fa-send"></i> Enviar Teste</button>';
    echo '</div></div>';
    echo '</form></div></div></div>';

    echo '<div class="col-md-5">';

    // Quick variable reference for test messages
    $testVars = [
        '{firstname}'   => 'Primeiro nome do cliente',
        '{lastname}'    => 'Sobrenome do cliente',
        '{empresa}'     => 'Nome da sua empresa',
        '{email}'       => 'E-mail do cliente',
        '{phone}'       => 'Telefone do cliente',
        '{date}'        => 'Data atual',
        '{time}'        => 'Hora atual',
    ];
    echo '<div class="panel panel-info">';
    echo '<div class="panel-heading"><i class="fa fa-code"></i> Variáveis disponíveis <small style="opacity:.8;">— clique para inserir</small></div>';
    echo '<div class="panel-body" style="padding:0;">';
    echo '<table class="table table-condensed" style="margin:0;font-size:12px;">';
    echo '<thead><tr><th style="width:44%;">Variável</th><th>Descrição</th></tr></thead><tbody>';
    foreach ($testVars as $var => $desc) {
        echo '<tr style="cursor:pointer;" onclick="nwTestInsertVar(\'' . $var . '\')">';
        echo '<td><code>' . SecurityHelper::e($var) . '</code></td>';
        echo '<td style="color:#555;">' . SecurityHelper::e($desc) . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
    echo '<div class="panel-footer" style="font-size:11px;color:#777;">';
    echo '<i class="fa fa-info-circle"></i> No teste, variáveis <strong>não são substituídas</strong> — o texto é enviado como digitado. Use valores reais para testar.';
    echo '</div></div>';

    echo '</div>';
    echo '</div>';
    echo '<script>
function nwTestInsertVar(v) {
    var ta = document.querySelector("textarea[name=message]");
    if (!ta) return;
    var s = ta.selectionStart, e = ta.selectionEnd;
    ta.value = ta.value.substring(0, s) + v + ta.value.substring(e);
    ta.selectionStart = ta.selectionEnd = s + v.length;
    ta.focus();
}
</script>';
}

function nw_post_test(string $moduleLink): void
{
    $instanceId = (int)($_POST['instance_id'] ?? 0);
    $phone      = SecurityHelper::sanitize($_POST['phone'] ?? '');
    $message    = trim($_POST['message'] ?? '');

    nw_render_nav($moduleLink, 'test');
    echo '<h2 style="margin-top:0;"><i class="fa fa-paper-plane-o"></i> Teste de Envio</h2>';

    if (!$instanceId || !$phone || !$message) {
        echo '<div class="alert alert-danger"><i class="fa fa-times-circle"></i> Preencha todos os campos.</div>';
        nw_render_test($moduleLink);
        return;
    }

    $normalized = PhoneHelper::normalize($phone, SettingsService::get('default_country_code', '55'));
    if (!$normalized) {
        echo '<div class="alert alert-danger"><i class="fa fa-times-circle"></i> Telefone inválido: <strong>' . SecurityHelper::e($phone) . '</strong></div>';
        nw_render_test($moduleLink);
        return;
    }

    $inst = InstanceService::getById($instanceId);
    if (!$inst) {
        echo '<div class="alert alert-danger"><i class="fa fa-times-circle"></i> Instância não encontrada.</div>';
        nw_render_test($moduleLink);
        return;
    }

    $client = new ApiClient($inst->api_base_url, $inst->api_token, $inst->instance_id ?? '');
    $result = $client->sendText($normalized, $message);

    LogService::log([
        'event_name'          => 'test',
        'instance_id'         => $inst->id,
        'phone'               => $normalized,
        'message_type'        => 'text',
        'message'             => $message,
        'whatsapp_message_id' => $result['message_id'] ?? null,
        'status'              => $result['success'] ? 'sent' : 'failed',
        'http_code'           => $result['http_code'],
        'response_body'       => SecurityHelper::stripToken(substr($result['response_body'] ?? '', 0, 1000), $inst->api_token),
        'error_message'       => $result['error_message'],
        'created_at'          => date('Y-m-d H:i:s'),
        'sent_at'             => $result['success'] ? date('Y-m-d H:i:s') : null,
    ]);

    if ($result['success']) {
        $midInfo = !empty($result['message_id']) ? ' &nbsp;<code>' . SecurityHelper::e($result['message_id']) . '</code>' : '';
        echo '<div class="alert alert-success"><i class="fa fa-check-circle"></i> Mensagem enviada com sucesso! <small>HTTP ' . (int)$result['http_code'] . '</small>' . $midInfo . '</div>';
    } else {
        echo '<div class="alert alert-danger"><i class="fa fa-times-circle"></i> Erro ao enviar: <strong>' . SecurityHelper::e($result['error_message'] ?? 'Erro desconhecido') . '</strong> <small>(HTTP ' . (int)$result['http_code'] . ')</small></div>';
    }

    nw_render_test($moduleLink);
}

// -------------------------------------------------------
// Communication (mass broadcast)
// -------------------------------------------------------
function nw_render_communication(string $moduleLink, array $result = []): void
{
    $instances = InstanceService::getEnabled();
    $varDescs  = TemplateParser::getVariableDescriptions();

    // Load products and groups for the product filters
    try {
        $products = \Illuminate\Database\Capsule\Manager::table('tblproducts')
            ->orderBy('gid')->orderBy('name')
            ->get(['id', 'name', 'gid'])
            ->toArray();
        $productGroups = \Illuminate\Database\Capsule\Manager::table('tblproductgroups')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->toArray();
    } catch (\Exception $e) {
        $products      = [];
        $productGroups = [];
    }

    // Index products by group for easy rendering
    $productsByGroup = [];
    $noGroupProducts = [];
    foreach ($products as $p) {
        if ($p->gid) {
            $productsByGroup[(int)$p->gid][] = $p;
        } else {
            $noGroupProducts[] = $p;
        }
    }
    $groupNames = [];
    foreach ($productGroups as $g) {
        $groupNames[(int)$g->id] = $g->name;
    }

    echo '<h2 style="margin-top:0;"><i class="fa fa-bullhorn"></i> Comunicação em Massa</h2>';

    if (!empty($result['queued'])) {
        echo '<div class="alert alert-success"><i class="fa fa-check-circle"></i> <strong>' . (int)$result['queued'] . '</strong> mensagem(ns) adicionada(s) à fila com sucesso.</div>';
    }
    if (!empty($result['error'])) {
        echo '<div class="alert alert-danger"><i class="fa fa-times-circle"></i> ' . SecurityHelper::e($result['error']) . '</div>';
    }
    if (!empty($result['skipped'])) {
        echo '<div class="alert alert-warning"><i class="fa fa-exclamation-triangle"></i> <strong>' . (int)$result['skipped'] . '</strong> cliente(s) ignorado(s) (sem telefone ou WhatsApp desativado).</div>';
    }

    echo '<div class="row">';
    echo '<div class="col-md-7">';
    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>Compor Mensagem</strong></div>';
    echo '<div class="panel-body">';
    echo '<form method="POST" action="' . $moduleLink . '&amp;action=communication" class="form-horizontal">';

    // Instance
    echo '<div class="form-group">';
    echo '<label class="col-sm-4 control-label">Instância</label>';
    echo '<div class="col-sm-6"><select name="instance_id" class="form-control">';
    echo '<option value="">Automático (balanceamento)</option>';
    foreach ($instances as $inst) {
        echo '<option value="' . (int)$inst->id . '">' . SecurityHelper::e($inst->name) . '</option>';
    }
    echo '</select></div></div>';

    // Audience filter
    echo '<div class="form-group">';
    echo '<label class="col-sm-4 control-label">Destinatários</label>';
    echo '<div class="col-sm-6"><select name="audience" class="form-control" id="nw-audience" onchange="nwAudienceChange(this.value)">';
    echo '<option value="all">Todos os clientes ativos</option>';
    echo '<option value="active_services">Clientes com serviços ativos</option>';
    echo '<option value="overdue">Clientes com faturas vencidas</option>';
    echo '<option value="unpaid">Clientes com faturas em aberto (Unpaid)</option>';
    echo '<option value="product">Clientes com produto(s) específico(s)</option>';
    echo '<option value="product_group">Clientes por grupo de produtos</option>';
    echo '<option value="specific_clients">Clientes específicos</option>';
    echo '</select></div></div>';

    // Product checkboxes (shown when audience = product)
    if (!empty($products)) {
        echo '<div class="form-group" id="nw-product-row" style="display:none;">';
        echo '<label class="col-sm-4 control-label">Produtos</label>';
        echo '<div class="col-sm-7">';
        echo '<div style="max-height:220px;overflow-y:auto;border:1px solid #ccc;border-radius:4px;padding:8px;background:#fff;">';

        // Render grouped
        foreach ($productsByGroup as $gid => $prods) {
            $gName = SecurityHelper::e($groupNames[$gid] ?? 'Grupo ' . $gid);
            echo '<div style="font-weight:bold;color:#555;font-size:11px;text-transform:uppercase;margin:6px 0 3px;">' . $gName . '</div>';
            foreach ($prods as $p) {
                echo '<label style="font-weight:normal;display:block;margin:2px 0;">';
                echo '<input type="checkbox" name="product_ids[]" value="' . (int)$p->id . '" style="margin-right:5px;">';
                echo SecurityHelper::e($p->name) . '</label>';
            }
        }
        if (!empty($noGroupProducts)) {
            if (!empty($productsByGroup)) {
                echo '<div style="font-weight:bold;color:#555;font-size:11px;text-transform:uppercase;margin:6px 0 3px;">Sem Grupo</div>';
            }
            foreach ($noGroupProducts as $p) {
                echo '<label style="font-weight:normal;display:block;margin:2px 0;">';
                echo '<input type="checkbox" name="product_ids[]" value="' . (int)$p->id . '" style="margin-right:5px;">';
                echo SecurityHelper::e($p->name) . '</label>';
            }
        }

        echo '</div>';
        echo '<div style="margin-top:5px;">';
        echo '<a href="#" onclick="nwCheckAll(true);return false;" style="font-size:11px;">Selecionar todos</a> &nbsp;|&nbsp; ';
        echo '<a href="#" onclick="nwCheckAll(false);return false;" style="font-size:11px;">Desmarcar todos</a>';
        echo '</div>';
        echo '</div></div>';
    }

    // Product group dropdown (shown when audience = product_group)
    if (!empty($productGroups)) {
        echo '<div class="form-group" id="nw-product-group-row" style="display:none;">';
        echo '<label class="col-sm-4 control-label">Grupo de Produtos</label>';
        echo '<div class="col-sm-6"><select name="product_group_id" class="form-control">';
        echo '<option value="">Selecione um grupo</option>';
        foreach ($productGroups as $g) {
            echo '<option value="' . (int)$g->id . '">' . SecurityHelper::e($g->name) . '</option>';
        }
        echo '</select></div></div>';
    }

    // Specific clients search panel (shown when audience = specific_clients)
    $ajaxUrl = $moduleLink . '&amp;action=communication&amp;subaction=ajax_client_search';
    echo '<div class="form-group" id="nw-specific-clients-row" style="display:none;">';
    echo '<label class="col-sm-4 control-label">Clientes</label>';
    echo '<div class="col-sm-7">';
    echo '<div style="position:relative;">';
    echo '<input type="text" id="nw-client-search" class="form-control" placeholder="Buscar por nome, empresa, e-mail ou ID..." autocomplete="off">';
    echo '<div id="nw-client-results" style="display:none;position:absolute;width:100%;z-index:1000;border:1px solid #ccc;border-top:none;border-radius:0 0 4px 4px;background:#fff;max-height:200px;overflow-y:auto;box-shadow:0 4px 6px rgba(0,0,0,.12);"></div>';
    echo '</div>';
    echo '<div id="nw-client-selected" style="margin-top:8px;min-height:22px;"><span style="color:#999;font-size:12px;">Nenhum cliente selecionado</span></div>';
    echo '<input type="hidden" name="specific_client_ids" id="nw-specific-client-ids" value="">';
    echo '<span class="help-block">Digite para buscar e clique para adicionar. Envio não exige status ativo.</span>';
    echo '</div></div>';
    echo '<script>var nwAjaxUrl=' . json_encode($moduleLink . '&action=communication&subaction=ajax_client_search') . ';</script>';

    // Message
    echo '<div class="form-group">';
    echo '<label class="col-sm-4 control-label">Mensagem</label>';
    echo '<div class="col-sm-7">';
    echo '<textarea name="message" rows="8" class="form-control" style="font-family:monospace;" placeholder="Digite sua mensagem..."></textarea>';
    echo '<span class="help-block">Use as variáveis listadas ao lado. Clique para inserir.</span>';
    echo '</div></div>';

    echo '<div class="form-group"><div class="col-sm-offset-4 col-sm-8">';
    echo '<button type="submit" class="btn btn-primary" onclick="return confirm(\'Confirma o envio para todos os destinatários filtrados?\')"><i class="fa fa-send"></i> Adicionar à Fila</button>';
    echo '</div></div>';
    echo '</form>';
    echo '</div></div>';
    echo '</div>';

    // Variable panel
    echo '<div class="col-md-5">';
    echo '<div class="panel panel-info">';
    echo '<div class="panel-heading"><i class="fa fa-code"></i> Variáveis disponíveis <small style="opacity:.8;">— clique para inserir</small></div>';
    echo '<div class="panel-body" style="padding:0;">';
    echo '<table class="table table-condensed" style="margin:0;font-size:12px;">';
    echo '<thead><tr><th style="width:40%;">Variável</th><th>Descrição</th></tr></thead><tbody>';

    // Only broadcast-relevant variables
    $broadcastVars = [
        '{firstname}', '{lastname}', '{companyname}', '{empresa}', '{email}', '{phone}', '{date}', '{time}',
    ];
    foreach ($broadcastVars as $var) {
        if (!isset($varDescs[$var])) continue;
        $info = $varDescs[$var];
        echo '<tr style="cursor:pointer;" onclick="nwInsertVar(\'' . $var . '\')" title="Exemplo: ' . SecurityHelper::e($info['ex']) . '">';
        echo '<td><code>' . SecurityHelper::e($var) . '</code></td>';
        echo '<td style="color:#555;">' . SecurityHelper::e($info['desc']) . '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
    echo '</div>';
    echo '<div class="panel-footer" style="font-size:11px;color:#777;">';
    echo '<i class="fa fa-exclamation-triangle text-warning"></i> Mensagens processadas pelo cron. Clientes sem WhatsApp são ignorados.';
    echo '</div>';
    echo '</div>';
    echo '</div>';
    echo '</div>';

    echo '<script>
function nwAudienceChange(v) {
    var pr = document.getElementById("nw-product-row");
    var gr = document.getElementById("nw-product-group-row");
    var sc = document.getElementById("nw-specific-clients-row");
    if (pr) pr.style.display = (v === "product") ? "" : "none";
    if (gr) gr.style.display = (v === "product_group") ? "" : "none";
    if (sc) sc.style.display = (v === "specific_clients") ? "" : "none";
}
function nwCheckAll(checked) {
    var boxes = document.querySelectorAll("input[name=\'product_ids[]\']");
    for (var i = 0; i < boxes.length; i++) boxes[i].checked = checked;
}
function nwInsertVar(v) {
    var ta = document.querySelector("textarea[name=message]");
    if (!ta) return;
    var s = ta.selectionStart, e = ta.selectionEnd;
    ta.value = ta.value.substring(0, s) + v + ta.value.substring(e);
    ta.selectionStart = ta.selectionEnd = s + v.length;
    ta.focus();
}

// --- Specific clients search ---
var nwSelectedClients = {};
var nwSearchTimer = null;
var nwLastResults = [];

function nwEscHtml(s) {
    return String(s).replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;");
}

(function() {
    var inp = document.getElementById("nw-client-search");
    if (!inp) return;
    inp.addEventListener("input", function() {
        clearTimeout(nwSearchTimer);
        var q = this.value.trim();
        var res = document.getElementById("nw-client-results");
        if (q.length < 2) { res.style.display = "none"; return; }
        nwSearchTimer = setTimeout(function() {
            fetch(nwAjaxUrl + "&q=" + encodeURIComponent(q))
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    var res = document.getElementById("nw-client-results");
                    nwLastResults = data.results || [];
                    if (!nwLastResults.length) {
                        res.innerHTML = \'<div style="padding:8px 12px;color:#999;font-size:13px;">Nenhum cliente encontrado</div>\';
                    } else {
                        res.innerHTML = nwLastResults.map(function(c, i) {
                            var n  = nwEscHtml(c.name);
                            var em = nwEscHtml(c.email);
                            var st = c.status === "Active"
                                ? \'<span style="color:green;font-weight:bold;">&#10003; Ativo</span>\'
                                : \'<span style="color:#999;">\' + nwEscHtml(c.status) + \'</span>\';
                            return \'<div style="padding:7px 12px;cursor:pointer;border-bottom:1px solid #f0f0f0;font-size:13px;" onmousedown="nwSelectByIdx(\' + i + \')">\'
                                + \'<strong>\' + n + \'</strong> <span style="color:#777;font-size:11px;">&lt;\' + em + \'&gt; #\' + c.id + \' \' + st + \'</span>\'
                                + \'</div>\';
                        }).join("");
                    }
                    res.style.display = "";
                })
                .catch(function() {});
        }, 300);
    });
    inp.addEventListener("blur", function() {
        setTimeout(function() {
            var res = document.getElementById("nw-client-results");
            if (res) res.style.display = "none";
        }, 250);
    });
})();

function nwSelectByIdx(i) {
    var c = nwLastResults[i];
    if (!c) return;
    nwSelectedClients[c.id] = c.name;
    nwUpdateSelectedList();
    var inp = document.getElementById("nw-client-search");
    var res = document.getElementById("nw-client-results");
    if (inp) inp.value = "";
    if (res) res.style.display = "none";
}
function nwRemoveClient(id) {
    delete nwSelectedClients[id];
    nwUpdateSelectedList();
}
function nwUpdateSelectedList() {
    var ids = Object.keys(nwSelectedClients);
    document.getElementById("nw-specific-client-ids").value = ids.join(",");
    var container = document.getElementById("nw-client-selected");
    if (!ids.length) {
        container.innerHTML = \'<span style="color:#999;font-size:12px;">Nenhum cliente selecionado</span>\';
        return;
    }
    container.innerHTML = ids.map(function(id) {
        return \'<span class="label label-primary" style="margin:2px 2px 4px;display:inline-block;font-size:12px;padding:5px 8px;font-weight:normal;">\' + nwEscHtml(nwSelectedClients[id]) + \' <a href="#" onclick="nwRemoveClient(\' + id + \');return false;" style="color:#ddd;margin-left:4px;font-weight:bold;">&times;</a></span>\';
    }).join(" ");
}
</script>';
}

function nw_post_communication(string $moduleLink): void
{
    $instanceId       = !empty($_POST['instance_id']) ? (int)$_POST['instance_id'] : null;
    $audience         = SecurityHelper::sanitize($_POST['audience'] ?? 'all');
    $productIds       = array_map('intval', array_filter((array)($_POST['product_ids'] ?? [])));
    $productGroupId   = !empty($_POST['product_group_id']) ? (int)$_POST['product_group_id'] : null;
    $specificClientIds = array_values(array_unique(array_filter(array_map('intval',
        preg_split('/[\s,;]+/', $_POST['specific_client_ids'] ?? '')))));
    $message          = trim($_POST['message'] ?? '');

    if (empty($message)) {
        nw_render_nav($moduleLink, 'communication');
        nw_render_communication($moduleLink, ['error' => 'A mensagem não pode estar vazia.']);
        return;
    }

    if ($audience === 'product' && empty($productIds)) {
        nw_render_nav($moduleLink, 'communication');
        nw_render_communication($moduleLink, ['error' => 'Selecione ao menos um produto para filtrar.']);
        return;
    }

    if ($audience === 'product_group' && !$productGroupId) {
        nw_render_nav($moduleLink, 'communication');
        nw_render_communication($moduleLink, ['error' => 'Selecione um grupo de produtos para filtrar.']);
        return;
    }

    if ($audience === 'specific_clients' && empty($specificClientIds)) {
        nw_render_nav($moduleLink, 'communication');
        nw_render_communication($moduleLink, ['error' => 'Selecione ao menos um cliente específico para enviar.']);
        return;
    }

    // Resolve sender company name once for all messages
    try {
        $senderCompany = \Illuminate\Database\Capsule\Manager::table('tblconfiguration')
            ->where('setting', 'CompanyName')->value('value') ?? '';
    } catch (\Exception $e) {
        $senderCompany = '';
    }

    // Query clients based on audience
    try {
        if ($audience === 'specific_clients') {
            // Fetch exactly the requested client IDs regardless of status
            $query = \Illuminate\Database\Capsule\Manager::table('tblclients')
                ->whereIn('tblclients.id', $specificClientIds);
        } else {
            $query = \Illuminate\Database\Capsule\Manager::table('tblclients')
                ->where('tblclients.status', 'Active');

            if ($audience === 'active_services') {
                $query->whereExists(function ($q) {
                    $q->select(\Illuminate\Database\Capsule\Manager::raw(1))
                      ->from('tblhosting')
                      ->whereRaw('tblhosting.userid = tblclients.id')
                      ->where('tblhosting.domainstatus', 'Active');
                });
            } elseif ($audience === 'overdue') {
                $query->whereExists(function ($q) {
                    $q->select(\Illuminate\Database\Capsule\Manager::raw(1))
                      ->from('tblinvoices')
                      ->whereRaw('tblinvoices.userid = tblclients.id')
                      ->where('tblinvoices.status', 'Overdue');
                });
            } elseif ($audience === 'unpaid') {
                $query->whereExists(function ($q) {
                    $q->select(\Illuminate\Database\Capsule\Manager::raw(1))
                      ->from('tblinvoices')
                      ->whereRaw('tblinvoices.userid = tblclients.id')
                      ->where('tblinvoices.status', 'Unpaid');
                });
            } elseif ($audience === 'product' && !empty($productIds)) {
                $pids = $productIds;
                $query->whereExists(function ($q) use ($pids) {
                    $q->select(\Illuminate\Database\Capsule\Manager::raw(1))
                      ->from('tblhosting')
                      ->whereRaw('tblhosting.userid = tblclients.id')
                      ->whereIn('tblhosting.packageid', $pids)
                      ->whereIn('tblhosting.domainstatus', ['Active', 'Suspended']);
                });
            } elseif ($audience === 'product_group' && $productGroupId) {
                $gid = $productGroupId;
                $query->whereExists(function ($q) use ($gid) {
                    $q->select(\Illuminate\Database\Capsule\Manager::raw(1))
                      ->from('tblhosting')
                      ->join('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')
                      ->whereRaw('tblhosting.userid = tblclients.id')
                      ->where('tblproducts.gid', $gid)
                      ->whereIn('tblhosting.domainstatus', ['Active', 'Suspended']);
                });
            }
        }

        $clients = $query->get()->toArray();
    } catch (\Throwable $e) {
        nw_render_nav($moduleLink, 'communication');
        nw_render_communication($moduleLink, ['error' => 'Erro ao buscar clientes: ' . $e->getMessage()]);
        return;
    }

    $countryCode = SettingsService::get('default_country_code', '55');
    $queued  = 0;
    $skipped = 0;
    $now     = date('Y-m-d H:i:s');

    foreach ($clients as $client) {
        $pref = \Illuminate\Database\Capsule\Manager::table('mod_notreve_whatsapp_client_preferences')
            ->where('client_id', $client->id)
            ->first();

        if ($pref && !(bool)$pref->whatsapp_enabled) {
            $skipped++;
            continue;
        }

        $rawPhone = ($pref && !empty($pref->phone_override)) ? $pref->phone_override : ($client->phonenumber ?? '');
        $phone    = PhoneHelper::normalize($rawPhone, $countryCode);

        if (!$phone) {
            $skipped++;
            continue;
        }

        $data = [
            'firstname'   => $client->firstname ?? '',
            'lastname'    => $client->lastname ?? '',
            'companyname' => $client->companyname ?? '',
            'empresa'     => $senderCompany,
            'email'       => $client->email ?? '',
            'phone'       => $phone,
            'date'        => date('d/m/Y'),
            'time'        => date('H:i'),
        ];

        $parsedMessage = TemplateParser::parse($message, $data, true);

        QueueService::add([
            'event_name'   => 'broadcast',
            'client_id'    => $client->id,
            'client_name'  => trim(($client->firstname ?? '') . ' ' . ($client->lastname ?? ''))
                              . (!empty($client->companyname) ? ' / ' . $client->companyname : ''),
            'instance_id'  => $instanceId,
            'phone'        => $phone,
            'message'      => $parsedMessage,
            'message_type' => 'text',
            'status'       => 'pending',
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        $queued++;
    }

    nw_render_nav($moduleLink, 'communication');
    nw_render_communication($moduleLink, ['queued' => $queued, 'skipped' => $skipped]);
}
