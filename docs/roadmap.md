# Roadmap

---

## Versão 0.1.0 — Estrutura Base

- [x] Estrutura inicial do repositório
- [x] Base do Addon Module para WHMCS
- [x] Configurações gerais pelo painel
- [x] Cadastro de múltiplas instâncias/conexões
- [x] Sistema de templates editáveis
- [x] Fila local de mensagens
- [x] Processamento via cron
- [x] Logs de envio e tentativas
- [x] Cliente HTTP centralizado (ApiClient)
- [x] Eventos financeiros básicos (fatura, pagamento, lembrete, vencida)
- [x] Eventos de ticket
- [x] Eventos de serviço
- [x] Eventos de pedido e cliente
- [x] Normalização de telefone (PhoneHelper)
- [x] Tela de teste de envio
- [x] Dashboard com estatísticas
- [x] Documentação inicial

---

## Versão 0.2.0 — PDF e Retry Avançado

- [ ] Envio de PDF de fatura via AttachmentService
- [ ] InvoicePdfService completo com geração via WHMCS
- [ ] Retry com backoff exponencial
- [ ] Fallback automático configurável
- [ ] Balanceamento por peso entre instâncias
- [ ] Health check de instâncias
- [ ] Limpeza automática de registros antigos (configurável)
- [ ] Exportação de logs (CSV)
- [ ] Melhorias na tela de fila (paginação, filtros avançados)

---

## Versão 0.3.0 — Preferências por Cliente

- [ ] Opt-in/opt-out por cliente
- [ ] Telefone alternativo por cliente (phone_override)
- [ ] Preferência de horário de envio por cliente
- [ ] Histórico de mensagens por cliente
- [ ] Notificação para clientes sobre ativação do serviço de WhatsApp
- [ ] Eventos de ticket do cliente respondendo (TicketUserReply)
- [ ] Eventos de ticket fechado

---

## Versão 0.4.0 — Relatórios e Integrações Avançadas

- [ ] Webhook de status de entrega da mensagem (se disponível na API)
- [ ] Dashboard com gráficos de envio
- [ ] Relatório de taxa de entrega por instância
- [ ] Multi-idioma avançado (inglês completo)
- [ ] Suporte a variáveis customizadas nos templates
- [ ] Agendamento de mensagens (scheduled sending)
- [ ] Mensagens em massa para segmento de clientes
- [ ] Integração com módulo de afiliados do WHMCS

---

## Versão 1.0.0 — Estável para Produção

- [ ] Testes automatizados
- [ ] Documentação completa em inglês
- [ ] Compatibilidade verificada com WHMCS 8.x LTS
- [ ] Revisão completa de segurança
- [ ] Suporte oficial

---

## Ecossistema Notreve WhatsApp Plugins

Após a estabilização deste plugin, o ecossistema se expandirá para:

| Plugin | Status |
|--------|--------|
| `notreve-whatsapp-plugin-whmcs` | Em desenvolvimento |
| `notreve-whatsapp-plugin-blesta` | Planejado |
| `notreve-whatsapp-plugin-wordpress` | Planejado |
| `notreve-whatsapp-plugin-woocommerce` | Planejado |
| `notreve-whatsapp-plugin-clientexec` | Planejado |
| `notreve-whatsapp-plugin-hostbill` | Planejado |
| `notreve-whatsapp-plugin-mkauth` | Planejado |
| `notreve-whatsapp-plugin-n8n` | Planejado |

---

## Sugerir Funcionalidades

Abra uma issue em: [github.com/notrevetecnologia/notreve-whatsapp-plugin-whmcs/issues](https://github.com/notrevetecnologia/notreve-whatsapp-plugin-whmcs/issues)
