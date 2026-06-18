# Changelog

Todas as mudanças notáveis neste projeto serão documentadas neste arquivo.

O formato é baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.0.0/).

---

## [0.1.0] - Initial development

### Adicionado

- Estrutura inicial do repositório
- Base do Addon Module para WHMCS (`notreve_whatsapp`)
- Hooks básicos para captura de eventos do WHMCS
- Tela de configurações gerais
- Cadastro de múltiplas instâncias/conexões WhatsApp
- Sistema de templates de mensagens editáveis
- Fila local de envio (`mod_notreve_whatsapp_queue`)
- Processador da fila via cron (`cron.php`)
- Logs de envio (`mod_notreve_whatsapp_logs`)
- Logs de tentativas (`mod_notreve_whatsapp_attempts`)
- Cliente HTTP centralizado para a Notreve WhatsApp API (`ApiClient.php`)
- Templates padrão para eventos financeiros em português do Brasil
- Suporte inicial a envio de texto
- Estrutura preparada para envio de PDF/anexos
- Migrations SQL de instalação e desinstalação
- Documentação inicial em `docs/`
- Exemplos de templates em `examples/`
- Suporte a múltiplos idiomas (pt-BR e en)
