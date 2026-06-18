-- ============================================================
-- Notreve WhatsApp Plugin for WHMCS
-- Uninstall Migration
-- ============================================================
-- ATENÇÃO: Executar este script removerá PERMANENTEMENTE
-- todas as tabelas do plugin, incluindo histórico de mensagens,
-- logs, configurações e instâncias cadastradas.
-- Esta operação NÃO pode ser desfeita.
-- ============================================================

DROP TABLE IF EXISTS `mod_notreve_whatsapp_attempts`;
DROP TABLE IF EXISTS `mod_notreve_whatsapp_logs`;
DROP TABLE IF EXISTS `mod_notreve_whatsapp_queue`;
DROP TABLE IF EXISTS `mod_notreve_whatsapp_client_preferences`;
DROP TABLE IF EXISTS `mod_notreve_whatsapp_templates`;
DROP TABLE IF EXISTS `mod_notreve_whatsapp_instances`;
DROP TABLE IF EXISTS `mod_notreve_whatsapp_settings`;
