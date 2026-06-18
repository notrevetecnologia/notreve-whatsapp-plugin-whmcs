<?php

namespace NotreveWhatsapp;

use Illuminate\Database\Capsule\Manager as Capsule;

class Installer
{
    public static function install(): array
    {
        $sql = file_get_contents(__DIR__ . '/../migrations/install.sql');

        if (!$sql) {
            return ['status' => 'error', 'description' => 'Could not read install.sql'];
        }

        try {
            // Ensure 4-byte characters can be stored (e.g. emojis users add to templates)
            try { Capsule::statement('SET NAMES utf8mb4'); } catch (\Exception $ignored) {}

            // Strip single-line SQL comments before splitting on ';'
            $lines    = explode("\n", $sql);
            $lines    = array_filter($lines, function ($line) {
                return strpos(trim($line), '--') !== 0;
            });
            $cleanSql = implode("\n", $lines);

            $statements = array_filter(
                array_map('trim', explode(';', $cleanSql)),
                fn($s) => !empty($s)
            );

            foreach ($statements as $stmt) {
                if (!empty($stmt)) {
                    Capsule::statement($stmt);
                }
            }

            return ['status' => 'success'];
        } catch (\Exception $e) {
            return ['status' => 'error', 'description' => $e->getMessage()];
        }
    }

    /**
     * Ensures all default templates exist and repairs any that were corrupted by
     * a charset mismatch (4-byte emojis stored as "???").
     * Called on every admin page load — safe to run repeatedly.
     */
    public static function ensureDefaultTemplates(): void
    {
        // Ensure 4-byte characters can be stored (emojis added by users in templates)
        try { Capsule::statement('SET NAMES utf8mb4'); } catch (\Exception $ignored) {}

        // Only ✅ (U+2705), ⚠️ (U+26A0), ⏰ (U+23F0), ℹ️ (U+2139) and ➡️ (U+27A1)
        // are used below — all are BMP (3-byte UTF-8), safe on any MySQL charset.
        // 4-byte emojis like 💬 🎫 🔐 🛒 💰 🧾 are intentionally omitted because
        // they corrupt to "???" on servers still using MySQL utf8 (3-byte) charset.
        $defaults = [
            'invoice_created' => [
                'title'   => 'Fatura Criada',
                'message' => "Olá, {firstname}!\n\nNova cobrança gerada.\n\n➡️ Valor: R\$ {invoice_total}\n➡️ Vencimento: {invoice_due_date}\n➡️ Fatura: #{invoice_id}\n\nAcesse para visualizar e efetuar o pagamento:\n{invoice_url}\n\nSe tiver dúvidas, é só responder esta mensagem.",
            ],
            'invoice_paid' => [
                'title'   => 'Pagamento Confirmado',
                'message' => "Olá, {firstname}!\n\n✅ Pagamento confirmado.\n\nInformamos que seu pagamento foi confirmado com sucesso.\n\n➡️ Valor: R\$ {invoice_total}\n➡️ Fatura: #{invoice_id}\n\nAgradecemos a sua confiança.",
            ],
            'invoice_payment_reminder' => [
                'title'   => 'Lembrete de Fatura',
                'message' => "Olá, {firstname}!\n\n⏰ Lembrete de fatura.\n\nSua fatura vencerá nos próximos dias.\n\n➡️ Valor: R\$ {invoice_total}\n➡️ Vencimento: {invoice_due_date}\n➡️ Fatura: #{invoice_id}\n\nAcesse para efetuar o pagamento:\n{invoice_url}\n\nSe já efetuou o pagamento, desconsidere esta mensagem.",
            ],
            'invoice_overdue' => [
                'title'   => 'Fatura Vencida',
                'message' => "Olá, {firstname}!\n\n⚠️ Fatura vencida.\n\nSua fatura #{invoice_id} está vencida.\n\n➡️ Valor: R\$ {invoice_total}\n➡️ Vencimento: {invoice_due_date}\n\nRegularize o pagamento para evitar interrupções:\n{invoice_url}\n\nSe já efetuou o pagamento, desconsidere esta mensagem.",
            ],
            'invoice_cancelled' => [
                'title'   => 'Fatura Cancelada',
                'message' => "Olá, {firstname}!\n\nℹ️ Fatura cancelada.\n\nInformamos que a fatura #{invoice_id} foi cancelada em nosso sistema.\n\nSe tiver dúvidas, entre em contato com nosso suporte.",
            ],
            'ticket_opened' => [
                'title'   => 'Ticket Aberto',
                'message' => "Olá, {firstname}!\n\nTicket recebido.\n\nRecebemos seu ticket #{ticket_id}.\n\n➡️ Assunto: {ticket_subject}\n➡️ Status: {ticket_status}\n\nNossa equipe irá responder o mais breve possível.",
            ],
            'ticket_reply' => [
                'title'   => 'Ticket Respondido',
                'message' => "Olá, {firstname}!\n\nNova resposta no seu ticket.\n\nSeu ticket #{ticket_id} recebeu uma nova resposta.\n\n➡️ Assunto: {ticket_subject}\n➡️ Status: {ticket_status}\n\nAcesse sua área do cliente para visualizar os detalhes.",
            ],
            'ticket_user_reply' => [
                'title'   => 'Ticket Respondido pelo Cliente',
                'message' => "Olá, {firstname}!\n\nSua resposta foi recebida.\n\nRecebemos sua resposta ao ticket #{ticket_id}.\n\n➡️ Assunto: {ticket_subject}\n➡️ Status: {ticket_status}\n\nNossa equipe irá analisar e retornar em breve.",
            ],
            'ticket_closed' => [
                'title'   => 'Ticket Finalizado',
                'message' => "Olá, {firstname}!\n\n✅ Ticket finalizado.\n\nSeu ticket #{ticket_id} foi finalizado.\n\n➡️ Assunto: {ticket_subject}\n\nSe precisar de mais ajuda, abra um novo ticket a qualquer momento.",
            ],
            'password_changed' => [
                'title'   => 'Senha Alterada',
                'message' => "Olá, {firstname}!\n\nSenha alterada.\n\nSua senha foi alterada com sucesso.\n\nSe não foi você, entre em contato imediatamente com nosso suporte.",
            ],
            'client_created' => [
                'title'   => 'Conta Criada',
                'message' => "Olá, {firstname}!\n\n✅ Conta criada com sucesso.\n\nSua conta foi criada em nossa central.\n\nSeja bem-vindo(a)!",
            ],
            'order_created' => [
                'title'   => 'Pedido Criado',
                'message' => "Olá, {firstname}!\n\nPedido recebido.\n\nRecebemos seu pedido #{order_id}.\n\nAssim que houver uma atualização, avisaremos por aqui.",
            ],
            'order_accepted' => [
                'title'   => 'Pedido Aprovado',
                'message' => "Olá, {firstname}!\n\n✅ Pedido aprovado.\n\nSeu pedido #{order_id} foi aprovado com sucesso.\n\nEm breve seus serviços estarão disponíveis.",
            ],
            'service_activated' => [
                'title'   => 'Serviço Ativado',
                'message' => "Olá, {firstname}!\n\n✅ Serviço ativado.\n\nSeu serviço foi ativado com sucesso.\n\n➡️ Serviço: {service_product}\n➡️ ID: {service_id}",
            ],
            'service_suspended' => [
                'title'   => 'Serviço Suspenso',
                'message' => "Olá, {firstname}!\n\n⚠️ Serviço suspenso.\n\nSeu serviço foi suspenso.\n\n➡️ Serviço: {service_product}\n➡️ ID: {service_id}\n\nCaso tenha dúvidas, entre em contato com nosso suporte.",
            ],
            'service_unsuspended' => [
                'title'   => 'Serviço Reativado',
                'message' => "Olá, {firstname}!\n\n✅ Serviço reativado.\n\nSeu serviço foi reativado com sucesso.\n\n➡️ Serviço: {service_product}\n➡️ ID: {service_id}",
            ],
            'service_terminated' => [
                'title'   => 'Serviço Cancelado',
                'message' => "Olá, {firstname}!\n\nℹ️ Serviço cancelado.\n\nSeu serviço foi cancelado em nosso sistema.\n\n➡️ Serviço: {service_product}\n➡️ ID: {service_id}",
            ],
            'add_credit' => [
                'title'   => 'Crédito Adicionado',
                'message' => "Olá, {firstname}!\n\nCrédito adicionado.\n\nUm crédito de R\$ {credit} foi adicionado à sua conta.\n\nO saldo estará disponível para uso nas próximas faturas.",
            ],

            // ---- Novos eventos ----

            'client_login' => [
                'title'   => 'Login Detectado',
                'message' => "Olá, {firstname}!\n\nDetectamos um novo acesso à sua conta em {empresa}.\n\n➡️ Data: {date}\n➡️ Hora: {time}\n\nSe não foi você, entre em contato imediatamente com nosso suporte.",
            ],
            'quote_created' => [
                'title'   => 'Nova Cotação Disponível',
                'message' => "Olá, {firstname}!\n\nUma nova cotação foi preparada para você.\n\n➡️ Cotação: #{quote_id}\n➡️ Assunto: {quote_subject}\n➡️ Valor: R\$ {quote_total}\n➡️ Válida até: {quote_expiry}\n\nAcesse sua área do cliente para visualizar e responder.",
            ],
            'quote_status_change' => [
                'title'   => 'Status da Cotação Atualizado',
                'message' => "Olá, {firstname}!\n\nO status da sua cotação foi atualizado.\n\n➡️ Cotação: #{quote_id}\n➡️ Assunto: {quote_subject}\n➡️ Novo status: {quote_status}\n\nAcesse sua área do cliente para mais detalhes.",
            ],
            'invoice_6_days_late' => [
                'title'   => 'Fatura 6 Dias em Atraso',
                'message' => "Olá, {firstname}!\n\n⚠️ Sua fatura está {days_late} dias em atraso.\n\n➡️ Fatura: #{invoice_id}\n➡️ Valor: R\$ {invoice_total}\n➡️ Vencimento: {invoice_due_date}\n\nRegularize para evitar suspensão dos serviços:\n{invoice_url}",
            ],
            'invoice_15_days_late' => [
                'title'   => 'Fatura 15 Dias em Atraso',
                'message' => "Olá, {firstname}!\n\n⚠️ Atenção! Sua fatura está {days_late} dias em atraso.\n\n➡️ Fatura: #{invoice_id}\n➡️ Valor: R\$ {invoice_total}\n➡️ Vencimento: {invoice_due_date}\n\nEntraremos em contato para regularizar sua situação.\nPague agora e evite cancelamento:\n{invoice_url}",
            ],
            'domain_expiring_5_days' => [
                'title'   => 'Domínio Expirando em 5 Dias',
                'message' => "Olá, {firstname}!\n\n⏰ Seu domínio expira em {days_to_expiry} dias!\n\n➡️ Domínio: {domain_name}\n➡️ Expira em: {domain_expiry_date}\n\nRenove agora para não perder seu domínio.\nAcesse sua área do cliente e efetue a renovação.",
            ],
            'order_pending_3_days' => [
                'title'   => 'Pedido Pendente há 3 Dias',
                'message' => "Olá, {firstname}!\n\nSeu pedido #{order_id} está pendente há {days_pending} dias.\n\nPrecisa de ajuda para finalizar? Nossa equipe está à disposição.\nEntre em contato para que possamos ajudá-lo.",
            ],
            'service_suspended_45_days' => [
                'title'   => 'Serviço Suspenso há 45 Dias',
                'message' => "Olá, {firstname}!\n\nSeu serviço está suspenso há {suspended_days} dias.\n\n➡️ Serviço: {service_product}\n➡️ ID: {service_id}\n\nEntre em contato conosco para negociar a regularização e reativar seu serviço.",
            ],
            'service_check_3_months' => [
                'title'   => 'Como Está sua Experiência?',
                'message' => "Olá, {firstname}!\n\nJá fazem {months_active} meses desde que você ativou o serviço {service_product} conosco!\n\nGostaríamos de saber como tem sido sua experiência. Sua opinião é muito importante para nós.\n\nQualquer dúvida ou sugestão, é só responder esta mensagem.",
            ],
            'birthday_client' => [
                'title'   => 'Parabéns pelo Aniversário',
                'message' => "Olá, {firstname}!\n\nToda a equipe da {empresa} deseja a você um feliz aniversário!\n\nAgradecemos por confiar em nossos serviços. Conte sempre conosco!",
            ],
            'invoice_30_days_late' => [
                'title'   => 'Aviso Final — Fatura 30 Dias em Atraso',
                'message' => "Olá, {firstname}!\n\nAVISO FINAL: Sua fatura #{invoice_id} está {days_late} dias em atraso.\n\n➡️ Valor: R\$ {invoice_total}\n➡️ Vencimento: {invoice_due_date}\n\nO não pagamento poderá resultar em cancelamento definitivo dos serviços e encaminhamento para negativação.\n\nRegularize agora:\n{invoice_url}\n\nPara negociação, entre em contato imediatamente com nosso suporte.",
            ],
            'autologin_link' => [
                'title'   => 'Link de Acesso Seguro',
                'message' => "Olá, {firstname}!\n\nAqui está o seu link de acesso seguro para entrar na sua conta sem precisar de senha.\n\n➡️ Acesse: {autologin_url}\n\nO link é válido por {autologin_expiry} horas e pode ser usado apenas uma vez.\n\nSe não solicitou este acesso, ignore esta mensagem.",
            ],
            'phone_verification' => [
                'title'   => 'Verificação de Número WhatsApp',
                'message' => "Olá, {firstname}!\n\nSeu código de verificação do WhatsApp é:\n\n*{verification_code}*\n\nOu clique para verificar automaticamente:\n{verification_url}\n\nO código expira em {verification_expiry} minutos.\n\nSe não solicitou esta verificação, ignore esta mensagem.",
            ],
        ];

        $now = date('Y-m-d H:i:s');
        foreach ($defaults as $eventName => $tpl) {
            $existing = Capsule::table('mod_notreve_whatsapp_templates')
                ->where('event_name', $eventName)
                ->first();

            if (!$existing) {
                Capsule::table('mod_notreve_whatsapp_templates')->insert([
                    'event_name'      => $eventName,
                    'title'           => $tpl['title'],
                    'message'         => $tpl['message'],
                    'enabled'         => 1,
                    'send_attachment' => 0,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);
            } elseif (strpos($existing->message ?? '', '???') !== false) {
                // Template was corrupted by a charset mismatch — repair it automatically
                Capsule::table('mod_notreve_whatsapp_templates')
                    ->where('event_name', $eventName)
                    ->update([
                        'message'    => $tpl['message'],
                        'updated_at' => $now,
                    ]);
            }
        }
    }

    /**
     * Creates tables introduced in newer versions that may not exist on older installs.
     * Uses CREATE TABLE IF NOT EXISTS so it is safe to run repeatedly.
     */
    public static function ensureNewTables(): void
    {
        try { Capsule::statement('SET NAMES utf8mb4'); } catch (\Exception $ignored) {}

        $tables = [
            "CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_autologin_tokens` (
                `id`         INT AUTO_INCREMENT PRIMARY KEY,
                `client_id`  INT NOT NULL,
                `token`      VARCHAR(64) NOT NULL,
                `used`       TINYINT(1) DEFAULT 0,
                `used_at`    DATETIME NULL,
                `expires_at` DATETIME NULL,
                `created_at` DATETIME NULL,
                UNIQUE KEY `uq_token` (`token`),
                INDEX `idx_client_id` (`client_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_verifications` (
                `id`          INT AUTO_INCREMENT PRIMARY KEY,
                `client_id`   INT NOT NULL,
                `phone`       VARCHAR(50) NOT NULL,
                `code`        VARCHAR(10) NOT NULL,
                `token`       VARCHAR(50) NOT NULL,
                `verified`    TINYINT(1) DEFAULT 0,
                `attempts`    INT DEFAULT 0,
                `expires_at`  DATETIME NULL,
                `verified_at` DATETIME NULL,
                `created_at`  DATETIME NULL,
                `updated_at`  DATETIME NULL,
                UNIQUE KEY `uq_client_id` (`client_id`),
                UNIQUE KEY `uq_token` (`token`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_phone_cache` (
                `id`                  INT AUTO_INCREMENT PRIMARY KEY,
                `client_id`           INT NULL,
                `original_phone`      VARCHAR(50) NOT NULL,
                `normalized_original` VARCHAR(30) NOT NULL,
                `whatsapp_phone`      VARCHAR(30) NULL,
                `jid`                 VARCHAR(150) NULL,
                `is_valid`            TINYINT(1) DEFAULT 0,
                `rule_used`           VARCHAR(50) NULL,
                `verified_name`       VARCHAR(200) NULL,
                `checked_at`          DATETIME NULL,
                `expires_at`          DATETIME NULL,
                `created_at`          DATETIME NULL,
                `updated_at`          DATETIME NULL,
                UNIQUE KEY `uq_client_phone` (`client_id`, `normalized_original`),
                INDEX `idx_client_id` (`client_id`),
                INDEX `idx_expires_at` (`expires_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];

        foreach ($tables as $sql) {
            try {
                Capsule::statement($sql);
            } catch (\Exception $e) {
                LogService::debug('ensureNewTables error: ' . $e->getMessage());
            }
        }

        $defaults = [
            'phone_validation_enabled'          => '1',
            'phone_validation_force_every_send'=> '1',
            'phone_br_ninth_digit_fallback'     => '1',
            'phone_validation_cache_days'       => '30',
            'queue_use_current_phone_on_send'   => '1',
        ];
        foreach ($defaults as $key => $value) {
            try {
                $exists = Capsule::table('mod_notreve_whatsapp_settings')->where('setting_key', $key)->exists();
                if (!$exists) {
                    Capsule::table('mod_notreve_whatsapp_settings')->insert([
                        'setting_key' => $key,
                        'setting_value' => $value,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            } catch (\Exception $e) {
                LogService::debug('ensureNewTables setting error: ' . $e->getMessage());
            }
        }
    }

    /**
     * Adds columns introduced in newer versions to existing installations.
     * Safe to call on every admin page load — uses information_schema to skip
     * columns that already exist.
     */
    public static function ensureSchema(): void
    {
        $columns = [
            'mod_notreve_whatsapp_queue' => [
                'client_name' => "VARCHAR(200) NULL AFTER `client_id`",
            ],
            'mod_notreve_whatsapp_logs' => [
                'client_name'         => "VARCHAR(200) NULL AFTER `client_id`",
                'whatsapp_message_id' => "VARCHAR(150) NULL AFTER `attachment_name`",
            ],
        ];

        foreach ($columns as $table => $defs) {
            foreach ($defs as $column => $definition) {
                try {
                    Capsule::statement("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
                    // Column added — run backfill immediately for this table
                    self::backfillClientName($table);
                } catch (\Exception $e) {
                    // Error 1060 = "Duplicate column name" means it already exists — safe to ignore.
                    // Any other error means we couldn't run the migration (e.g. no ALTER privilege).
                    // LogService::log() and QueueService::add() have graceful fallbacks for this case.
                    if (strpos($e->getMessage(), '1060') === false
                        && stripos($e->getMessage(), 'Duplicate column') === false) {
                        LogService::debug('ensureSchema ALTER failed: ' . $e->getMessage());
                    }
                }
            }
        }
    }

    private static function backfillClientName(string $table): void
    {
        try {
            Capsule::statement("
                UPDATE `{$table}` t
                JOIN tblclients c ON c.id = t.client_id
                SET t.client_name = TRIM(CONCAT_WS(' / ',
                    NULLIF(TRIM(CONCAT(COALESCE(c.firstname,''), ' ', COALESCE(c.lastname,''))), ''),
                    NULLIF(TRIM(COALESCE(c.companyname, '')), '')
                ))
                WHERE t.client_name IS NULL AND t.client_id IS NOT NULL
            ");
        } catch (\Exception $e) {
            LogService::debug('ensureSchema backfill failed: ' . $e->getMessage());
        }
    }

    public static function uninstall(): array
    {
        $sql = file_get_contents(__DIR__ . '/../migrations/uninstall.sql');

        if (!$sql) {
            return ['status' => 'error', 'description' => 'Could not read uninstall.sql'];
        }

        try {
            $statements = array_filter(
                array_map('trim', explode(';', $sql)),
                fn($s) => !empty($s) && strpos($s, '--') !== 0
            );

            foreach ($statements as $stmt) {
                if (!empty($stmt)) {
                    Capsule::statement($stmt);
                }
            }

            return ['status' => 'success'];
        } catch (\Exception $e) {
            return ['status' => 'error', 'description' => $e->getMessage()];
        }
    }
}
