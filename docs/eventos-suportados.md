# Eventos Suportados

Tabela de todos os eventos suportados pelo plugin, com mapeamento para hooks do WHMCS.

---

## Tabela de Eventos

| Evento Amigável | Nome Interno | Hook WHMCS | Status | Observações |
|-----------------|-------------|------------|--------|-------------|
| Fatura criada | `invoice_created` | `InvoiceCreated` | Implementado | Dispara quando uma nova fatura é gerada |
| Fatura paga | `invoice_paid` | `InvoicePaid` | Implementado | Dispara quando o pagamento é confirmado |
| Lembrete de vencimento | `invoice_payment_reminder` | `InvoicePaymentReminder` | Implementado | Dispara pelos lembretes automáticos do WHMCS |
| Fatura vencida | `invoice_overdue` | `InvoiceOverdue` | Implementado | Dispara quando a fatura passa da data de vencimento |
| Ticket aberto | `ticket_opened` | `TicketOpen` | Implementado | Dispara quando um novo ticket é aberto pelo cliente |
| Ticket respondido | `ticket_reply` | `TicketAdminReply` | Implementado | Dispara quando o suporte responde ao ticket |
| Senha alterada | `password_changed` | `ClientAreaPasswordReset` | Implementado | Dispara após redefinição de senha na área do cliente |
| Cliente criado | `client_created` | `ClientAdd` | Implementado | Dispara quando uma nova conta de cliente é criada |
| Pedido criado | `order_created` | `OrderCreated` | Implementado | Dispara quando um novo pedido é realizado |
| Pedido aprovado | `order_accepted` | `OrderAccepted` | Implementado | Dispara quando o pedido é aprovado manualmente ou automaticamente |
| Serviço ativado | `service_activated` | `ServiceActivated` | Implementado | Dispara quando o serviço é ativado |
| Serviço suspenso | `service_suspended` | `ServiceSuspended` | Implementado | Dispara quando o serviço é suspenso por falta de pagamento |
| Serviço reativado | `service_unsuspended` | `ServiceUnsuspended` | Implementado | Dispara quando o serviço é reativado após regularização |
| Serviço cancelado | `service_terminated` | `ServiceTerminated` | Implementado | Dispara quando o serviço é cancelado/terminado |

---

## Eventos Planejados

| Evento Amigável | Nome Interno | Hook WHMCS | Status | Observações |
|-----------------|-------------|------------|--------|-------------|
| Fatura cancelada | `invoice_cancelled` | `InvoiceCancelled` | Planejado | v0.2.0 |
| Estorno | `invoice_refunded` | `InvoiceRefunded` | Planejado | v0.2.0 |
| Ticket cliente responde | `ticket_client_reply` | `TicketUserReply` | Planejado | v0.3.0 |
| Ticket fechado | `ticket_closed` | `TicketClose` | Planejado | v0.3.0 |
| Domínio registrado | `domain_registered` | `DomainRegistered` | Planejado | v0.4.0 |
| Domínio renovado | `domain_renewed` | `DomainRenewal` | Planejado | v0.4.0 |
| Domínio vencendo | `domain_expiry_notice` | `DomainExpiry` | Planejado | v0.4.0 |
| Login de cliente | `client_login` | `ClientLogin` | Planejado | v0.4.0 |

---

## Como os Hooks Funcionam

O plugin registra os hooks do WHMCS via `hooks.php`. Cada hook captura o evento e insere na fila de envio. A mensagem **não é enviada diretamente no hook** — ela é processada pelo cron posteriormente.

Isso garante que:
- O fluxo do WHMCS nunca seja interrompido por uma falha na API
- Os envios respeitem limites e intervalos configurados
- Haja retry automático em caso de falha

---

## Desativar Eventos Individualmente

Cada evento pode ser ativado ou desativado individualmente no painel:

**Addons → Notreve WhatsApp → Configurações → Eventos**

Mesmo que um hook seja registrado, a mensagem só será adicionada à fila se o evento estiver ativo.
