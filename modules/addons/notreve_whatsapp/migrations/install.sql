-- ============================================================
-- Notreve WhatsApp Plugin for WHMCS
-- Install Migration
-- ============================================================

-- Settings
CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_settings` (
    `id`            INT AUTO_INCREMENT PRIMARY KEY,
    `setting_key`   VARCHAR(100) NOT NULL,
    `setting_value` TEXT NULL,
    `created_at`    DATETIME NULL,
    `updated_at`    DATETIME NULL,
    UNIQUE KEY `uq_setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Instances / Connections
CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_instances` (
    `id`                    INT AUTO_INCREMENT PRIMARY KEY,
    `name`                  VARCHAR(150) NOT NULL,
    `api_base_url`          VARCHAR(255) NOT NULL,
    `api_token`             TEXT NOT NULL,
    `instance_id`           VARCHAR(150) NULL,
    `sender_number`         VARCHAR(50) NULL,
    `enabled`               TINYINT(1) DEFAULT 1,
    `priority`              INT DEFAULT 10,
    `weight`                INT DEFAULT 1,
    `status`                VARCHAR(50) DEFAULT 'unknown',
    `last_health_check_at`  DATETIME NULL,
    `last_error`            TEXT NULL,
    `daily_limit`           INT NULL,
    `minute_limit`          INT NULL,
    `allowed_events`        TEXT NULL,
    `created_at`            DATETIME NULL,
    `updated_at`            DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Message Templates
CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_templates` (
    `id`                    INT AUTO_INCREMENT PRIMARY KEY,
    `event_name`            VARCHAR(100) NOT NULL,
    `title`                 VARCHAR(150) NOT NULL,
    `message`               TEXT NOT NULL,
    `enabled`               TINYINT(1) DEFAULT 1,
    `send_attachment`       TINYINT(1) DEFAULT 0,
    `preferred_instance_id` INT NULL,
    `created_at`            DATETIME NULL,
    `updated_at`            DATETIME NULL,
    UNIQUE KEY `uq_event_name` (`event_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Message Queue
CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_queue` (
    `id`                INT AUTO_INCREMENT PRIMARY KEY,
    `event_name`        VARCHAR(100) NOT NULL,
    `client_id`         INT NULL,
    `client_name`       VARCHAR(200) NULL,
    `invoice_id`        INT NULL,
    `ticket_id`         INT NULL,
    `service_id`        INT NULL,
    `order_id`          INT NULL,
    `instance_id`       INT NULL,
    `phone`             VARCHAR(50) NULL,
    `message_type`      VARCHAR(50) DEFAULT 'text',
    `message`           TEXT NOT NULL,
    `attachment_path`   TEXT NULL,
    `attachment_url`    TEXT NULL,
    `attachment_name`   VARCHAR(255) NULL,
    `payload`           LONGTEXT NULL,
    `status`            VARCHAR(50) DEFAULT 'pending',
    `attempts`          INT DEFAULT 0,
    `max_attempts`      INT DEFAULT 3,
    `priority`          INT DEFAULT 10,
    `scheduled_at`      DATETIME NULL,
    `processed_at`      DATETIME NULL,
    `last_error`        TEXT NULL,
    `created_at`        DATETIME NULL,
    `updated_at`        DATETIME NULL,
    INDEX `idx_status` (`status`),
    INDEX `idx_scheduled_at` (`scheduled_at`),
    INDEX `idx_client_id` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- AutoLogin Tokens
CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_autologin_tokens` (
    `id`         INT AUTO_INCREMENT PRIMARY KEY,
    `client_id`  INT NOT NULL,
    `token`      VARCHAR(64) NOT NULL,
    `used`       TINYINT(1) DEFAULT 0,
    `used_at`    DATETIME NULL,
    `expires_at` DATETIME NULL,
    `created_at` DATETIME NULL,
    UNIQUE KEY `uq_token` (`token`),
    INDEX `idx_client_id` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Phone Verifications
CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_verifications` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Send Logs
CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_logs` (
    `id`                    INT AUTO_INCREMENT PRIMARY KEY,
    `queue_id`              INT NULL,
    `event_name`            VARCHAR(100) NULL,
    `client_id`             INT NULL,
    `client_name`           VARCHAR(200) NULL,
    `instance_id`           INT NULL,
    `phone`                 VARCHAR(50) NULL,
    `message_type`          VARCHAR(50) DEFAULT 'text',
    `message`               TEXT NULL,
    `attachment_name`       VARCHAR(255) NULL,
    `whatsapp_message_id`   VARCHAR(150) NULL,
    `status`                VARCHAR(50) NOT NULL,
    `http_code`             INT NULL,
    `response_body`         LONGTEXT NULL,
    `error_message`         TEXT NULL,
    `created_at`            DATETIME NULL,
    `sent_at`               DATETIME NULL,
    INDEX `idx_status` (`status`),
    INDEX `idx_client_id` (`client_id`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Attempt History
CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_attempts` (
    `id`                INT AUTO_INCREMENT PRIMARY KEY,
    `queue_id`          INT NOT NULL,
    `instance_id`       INT NULL,
    `attempt_number`    INT NOT NULL,
    `status`            VARCHAR(50) NOT NULL,
    `http_code`         INT NULL,
    `response_body`     LONGTEXT NULL,
    `error_message`     TEXT NULL,
    `created_at`        DATETIME NULL,
    INDEX `idx_queue_id` (`queue_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Client Preferences
CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_client_preferences` (
    `id`                INT AUTO_INCREMENT PRIMARY KEY,
    `client_id`         INT NOT NULL,
    `whatsapp_enabled`  TINYINT(1) DEFAULT 1,
    `phone_override`    VARCHAR(50) NULL,
    `created_at`        DATETIME NULL,
    `updated_at`        DATETIME NULL,
    UNIQUE KEY `uq_client_id` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;



-- Phone validation cache / WhatsApp number resolver
CREATE TABLE IF NOT EXISTS `mod_notreve_whatsapp_phone_cache` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Default Settings
-- ============================================================

INSERT IGNORE INTO `mod_notreve_whatsapp_settings` (`setting_key`, `setting_value`, `created_at`, `updated_at`) VALUES
('plugin_enabled',                  '0',    NOW(), NOW()),
('debug_mode',                      '0',    NOW(), NOW()),
('queue_enabled',                   '1',    NOW(), NOW()),
('queue_limit_per_run',             '20',   NOW(), NOW()),
('queue_sleep_between_messages',    '2',    NOW(), NOW()),
('queue_max_attempts',              '3',    NOW(), NOW()),
('queue_retry_delay_minutes',       '30',   NOW(), NOW()),
('phone_validation_enabled',          '1',    NOW(), NOW()),
('phone_validation_force_every_send','1',    NOW(), NOW()),
('phone_br_ninth_digit_fallback',     '1',    NOW(), NOW()),
('phone_validation_cache_days',       '30',   NOW(), NOW()),
('queue_use_current_phone_on_send',   '1',    NOW(), NOW()),
('send_invoice_pdf',                '0',    NOW(), NOW()),
('send_message_if_pdf_fails',       '1',    NOW(), NOW()),
('default_country_code',            '55',   NOW(), NOW()),
('api_commercial_url',              'https://whatsapp.notreve.com.br',          NOW(), NOW()),
('api_docs_url',                    'https://whatsapp.notreve.com.br', NOW(), NOW()),
('log_retention_days',              '90',   NOW(), NOW()),
('birthday_custom_field_id',        '',     NOW(), NOW());

-- ============================================================
-- Default Templates
-- ============================================================

-- Only BMP (3-byte) characters are used in default templates to ensure
-- compatibility with MySQL utf8 charset. Users may add 4-byte emojis manually
-- after confirming their server uses utf8mb4.
INSERT IGNORE INTO `mod_notreve_whatsapp_templates` (`event_name`, `title`, `message`, `enabled`, `send_attachment`, `created_at`, `updated_at`) VALUES

('invoice_created', 'Fatura Criada',
'Olá, {firstname}!\n\nNova cobrança gerada.\n\n➡️ Valor: R$ {invoice_total}\n➡️ Vencimento: {invoice_due_date}\n➡️ Fatura: #{invoice_id}\n\nAcesse para visualizar e efetuar o pagamento:\n{invoice_url}\n\nSe tiver dúvidas, é só responder esta mensagem.',
1, 1, NOW(), NOW()),

('invoice_paid', 'Pagamento Confirmado',
'Olá, {firstname}!\n\n✅ Pagamento confirmado.\n\nInformamos que seu pagamento foi confirmado com sucesso.\n\n➡️ Valor: R$ {invoice_total}\n➡️ Fatura: #{invoice_id}\n\nAgradecemos a sua confiança.',
1, 0, NOW(), NOW()),

('invoice_payment_reminder', 'Lembrete de Fatura',
'Olá, {firstname}!\n\n⏰ Lembrete de fatura.\n\nSua fatura vencerá nos próximos dias.\n\n➡️ Valor: R$ {invoice_total}\n➡️ Vencimento: {invoice_due_date}\n➡️ Fatura: #{invoice_id}\n\nAcesse para efetuar o pagamento:\n{invoice_url}\n\nSe já efetuou o pagamento, desconsidere esta mensagem.',
1, 1, NOW(), NOW()),

('invoice_overdue', 'Fatura Vencida',
'Olá, {firstname}!\n\n⚠️ Fatura vencida.\n\nSua fatura #{invoice_id} está vencida.\n\n➡️ Valor: R$ {invoice_total}\n➡️ Vencimento: {invoice_due_date}\n\nRegularize o pagamento para evitar interrupções:\n{invoice_url}\n\nSe já efetuou o pagamento, desconsidere esta mensagem.',
1, 0, NOW(), NOW()),

('invoice_cancelled', 'Fatura Cancelada',
'Olá, {firstname}!\n\nℹ️ Fatura cancelada.\n\nInformamos que a fatura #{invoice_id} foi cancelada em nosso sistema.\n\nSe tiver dúvidas, entre em contato com nosso suporte.',
1, 0, NOW(), NOW()),

('ticket_opened', 'Ticket Aberto',
'Olá, {firstname}!\n\nTicket recebido.\n\nRecebemos seu ticket #{ticket_id}.\n\n➡️ Assunto: {ticket_subject}\n➡️ Status: {ticket_status}\n\nNossa equipe irá responder o mais breve possível.',
1, 0, NOW(), NOW()),

('ticket_reply', 'Ticket Respondido',
'Olá, {firstname}!\n\nNova resposta no seu ticket.\n\nSeu ticket #{ticket_id} recebeu uma nova resposta.\n\n➡️ Assunto: {ticket_subject}\n➡️ Status: {ticket_status}\n\nAcesse sua área do cliente para visualizar os detalhes.',
1, 0, NOW(), NOW()),

('ticket_user_reply', 'Ticket Respondido pelo Cliente',
'Olá, {firstname}!\n\nSua resposta foi recebida.\n\nRecebemos sua resposta ao ticket #{ticket_id}.\n\n➡️ Assunto: {ticket_subject}\n➡️ Status: {ticket_status}\n\nNossa equipe irá analisar e retornar em breve.',
1, 0, NOW(), NOW()),

('ticket_closed', 'Ticket Finalizado',
'Olá, {firstname}!\n\n✅ Ticket finalizado.\n\nSeu ticket #{ticket_id} foi finalizado.\n\n➡️ Assunto: {ticket_subject}\n\nSe precisar de mais ajuda, abra um novo ticket a qualquer momento.',
1, 0, NOW(), NOW()),

('password_changed', 'Senha Alterada',
'Olá, {firstname}!\n\nSenha alterada.\n\nSua senha foi alterada com sucesso.\n\nSe não foi você, entre em contato imediatamente com nosso suporte.',
1, 0, NOW(), NOW()),

('client_created', 'Conta Criada',
'Olá, {firstname}!\n\n✅ Conta criada com sucesso.\n\nSua conta foi criada em nossa central.\n\nSeja bem-vindo(a)!',
1, 0, NOW(), NOW()),

('order_created', 'Pedido Criado',
'Olá, {firstname}!\n\nPedido recebido.\n\nRecebemos seu pedido #{order_id}.\n\nAssim que houver uma atualização, avisaremos por aqui.',
1, 0, NOW(), NOW()),

('order_accepted', 'Pedido Aprovado',
'Olá, {firstname}!\n\n✅ Pedido aprovado.\n\nSeu pedido #{order_id} foi aprovado com sucesso.\n\nEm breve seus serviços estarão disponíveis.',
1, 0, NOW(), NOW()),

('service_activated', 'Serviço Ativado',
'Olá, {firstname}!\n\n✅ Serviço ativado.\n\nSeu serviço foi ativado com sucesso.\n\n➡️ Serviço: {service_product}\n➡️ ID: {service_id}',
1, 0, NOW(), NOW()),

('service_suspended', 'Serviço Suspenso',
'Olá, {firstname}!\n\n⚠️ Serviço suspenso.\n\nSeu serviço foi suspenso.\n\n➡️ Serviço: {service_product}\n➡️ ID: {service_id}\n\nCaso tenha dúvidas, entre em contato com nosso suporte.',
1, 0, NOW(), NOW()),

('service_unsuspended', 'Serviço Reativado',
'Olá, {firstname}!\n\n✅ Serviço reativado.\n\nSeu serviço foi reativado com sucesso.\n\n➡️ Serviço: {service_product}\n➡️ ID: {service_id}',
1, 0, NOW(), NOW()),

('service_terminated', 'Serviço Cancelado',
'Olá, {firstname}!\n\nℹ️ Serviço cancelado.\n\nSeu serviço foi cancelado em nosso sistema.\n\n➡️ Serviço: {service_product}\n➡️ ID: {service_id}',
1, 0, NOW(), NOW()),

('add_credit', 'Crédito Adicionado',
'Olá, {firstname}!\n\nCrédito adicionado.\n\nUm crédito de R$ {credit} foi adicionado à sua conta.\n\nO saldo estará disponível para uso nas próximas faturas.',
1, 0, NOW(), NOW()),

('client_login', 'Login Detectado',
'Olá, {firstname}!\n\nDetectamos um novo acesso à sua conta em {empresa}.\n\n➡️ Data: {date}\n➡️ Hora: {time}\n\nSe não foi você, entre em contato imediatamente com nosso suporte.',
1, 0, NOW(), NOW()),

('quote_created', 'Nova Cotação Disponível',
'Olá, {firstname}!\n\nUma nova cotação foi preparada para você.\n\n➡️ Cotação: #{quote_id}\n➡️ Assunto: {quote_subject}\n➡️ Valor: R$ {quote_total}\n➡️ Válida até: {quote_expiry}\n\nAcesse sua área do cliente para visualizar e responder.',
1, 0, NOW(), NOW()),

('quote_status_change', 'Status da Cotação Atualizado',
'Olá, {firstname}!\n\nO status da sua cotação foi atualizado.\n\n➡️ Cotação: #{quote_id}\n➡️ Assunto: {quote_subject}\n➡️ Novo status: {quote_status}\n\nAcesse sua área do cliente para mais detalhes.',
1, 0, NOW(), NOW()),

('invoice_6_days_late', 'Fatura 6 Dias em Atraso',
'Olá, {firstname}!\n\n⚠️ Sua fatura está {days_late} dias em atraso.\n\n➡️ Fatura: #{invoice_id}\n➡️ Valor: R$ {invoice_total}\n➡️ Vencimento: {invoice_due_date}\n\nRegularize para evitar suspensão dos serviços:\n{invoice_url}',
1, 0, NOW(), NOW()),

('invoice_15_days_late', 'Fatura 15 Dias em Atraso',
'Olá, {firstname}!\n\n⚠️ Atenção! Sua fatura está {days_late} dias em atraso.\n\n➡️ Fatura: #{invoice_id}\n➡️ Valor: R$ {invoice_total}\n➡️ Vencimento: {invoice_due_date}\n\nEntraremos em contato para regularizar sua situação.\nPague agora e evite cancelamento:\n{invoice_url}',
1, 0, NOW(), NOW()),

('domain_expiring_5_days', 'Domínio Expirando em 5 Dias',
'Olá, {firstname}!\n\n⏰ Seu domínio expira em {days_to_expiry} dias!\n\n➡️ Domínio: {domain_name}\n➡️ Expira em: {domain_expiry_date}\n\nRenove agora para não perder seu domínio.\nAcesse sua área do cliente e efetue a renovação.',
1, 0, NOW(), NOW()),

('order_pending_3_days', 'Pedido Pendente há 3 Dias',
'Olá, {firstname}!\n\nSeu pedido #{order_id} está pendente há {days_pending} dias.\n\nPrecisa de ajuda para finalizar? Nossa equipe está à disposição.\nEntre em contato para que possamos ajudá-lo.',
1, 0, NOW(), NOW()),

('service_suspended_45_days', 'Serviço Suspenso há 45 Dias',
'Olá, {firstname}!\n\nSeu serviço está suspenso há {suspended_days} dias.\n\n➡️ Serviço: {service_product}\n➡️ ID: {service_id}\n\nEntre em contato conosco para negociar a regularização e reativar seu serviço.',
1, 0, NOW(), NOW()),

('service_check_3_months', 'Como Está sua Experiência?',
'Olá, {firstname}!\n\nJá fazem {months_active} meses desde que você ativou o serviço {service_product} conosco!\n\nGostaríamos de saber como tem sido sua experiência. Sua opinião é muito importante para nós.\n\nQualquer dúvida ou sugestão, é só responder esta mensagem.',
1, 0, NOW(), NOW()),

('birthday_client', 'Parabéns pelo Aniversário',
'Olá, {firstname}!\n\nToda a equipe da {empresa} deseja a você um feliz aniversário!\n\nAgradecemos por confiar em nossos serviços. Conte sempre conosco!',
1, 0, NOW(), NOW()),

('invoice_30_days_late', 'Aviso Final - Fatura 30 Dias em Atraso',
'Olá, {firstname}!\n\nAVISO FINAL: Sua fatura #{invoice_id} está {days_late} dias em atraso.\n\n➡️ Valor: R$ {invoice_total}\n➡️ Vencimento: {invoice_due_date}\n\nO não pagamento poderá resultar em cancelamento definitivo dos serviços e encaminhamento para negativação.\n\nRegularize agora:\n{invoice_url}\n\nPara negociação, entre em contato imediatamente com nosso suporte.',
1, 0, NOW(), NOW()),

('autologin_link', 'Link de Acesso Seguro',
'Olá, {firstname}!\n\nAqui está o seu link de acesso seguro para entrar na sua conta sem precisar de senha.\n\n➡️ Acesse: {autologin_url}\n\nO link é válido por {autologin_expiry} horas e pode ser usado apenas uma vez.\n\nSe não solicitou este acesso, ignore esta mensagem.',
1, 0, NOW(), NOW()),

('phone_verification', 'Verificação de Número WhatsApp',
'Olá, {firstname}!\n\nSeu código de verificação do WhatsApp é:\n\n*{verification_code}*\n\nOu clique para verificar automaticamente:\n{verification_url}\n\nO código expira em {verification_expiry} minutos.\n\nSe não solicitou esta verificação, ignore esta mensagem.',
1, 0, NOW(), NOW());
