# Fila e Cron

---

## Como Funciona a Fila

O plugin usa uma fila local no banco de dados para gerenciar todos os envios de mensagens.

Quando um evento ocorre no WHMCS (ex: fatura criada), o hook insere um registro na fila. O envio real acontece quando o cron processa os itens pendentes.

**Vantagens:**
- Envios não bloqueiam o fluxo do WHMCS
- Retry automático em caso de falha
- Controle de limites por instância
- Histórico completo de tentativas
- Resistência a instabilidades da API

---

## Status da Fila

| Status | Descrição |
|--------|-----------|
| `pending` | Aguardando processamento |
| `processing` | Sendo processado pelo cron neste momento |
| `sent` | Enviado com sucesso |
| `failed` | Falhou e excedeu o máximo de tentativas |
| `cancelled` | Cancelado manualmente |
| `waiting_retry` | Falhou, aguardando próxima tentativa |

---

## Fluxo de Processamento

```
1. Hook captura o evento
2. MessageService prepara os dados
3. QueueService insere na fila com status "pending"
4. WHMCS executa seu cron normalmente
5. Hook AfterCronJob dispara o QueueWorker automaticamente
6. QueueWorker busca itens com status "pending" ou "waiting_retry"
7. Para cada item:
   a. Valida telefone (PhoneHelper)
   b. Seleciona instância (InstanceSelector)
   c. Envia pela API (ApiClient)
   d. Registra log e tentativa (LogService)
   e. Atualiza status na fila
8. Se falhar: incrementa tentativas, agenda retry
9. Se atingir máx. tentativas: marca como "failed"
```

---

## Cron do WHMCS (recomendado)

**Nenhuma configuração extra é necessária.**

O plugin usa o hook `AfterCronJob` do próprio WHMCS para processar a fila automaticamente após cada execução do cron do WHMCS.

Basta garantir que o cron padrão do WHMCS já esteja configurado no servidor (o que normalmente já está em qualquer instalação ativa do WHMCS):

```
*/5 * * * * php /caminho/do/whmcs/cron.php
```

Isso é suficiente. O plugin não precisa de nenhuma entrada adicional no crontab.

---

## Cron Standalone (opcional)

O arquivo `cron.php` dentro da pasta do plugin existe como alternativa para execução manual ou testes isolados:

```bash
php /caminho/do/whmcs/modules/addons/notreve_whatsapp/cron.php
```

**Não é necessário adicioná-lo ao crontab do servidor** enquanto o cron padrão do WHMCS estiver rodando.

---

Linha recomendada (a cada 5 minutos):
```
*/5 * * * * php /caminho/completo/whmcs/modules/addons/notreve_whatsapp/cron.php >> /dev/null 2>&1
```

Para ver a saída do cron em um log (útil para debug):
```
*/5 * * * * php /caminho/completo/whmcs/modules/addons/notreve_whatsapp/cron.php >> /var/log/notreve_whatsapp_cron.log 2>&1
```

> Substitua `/caminho/completo/whmcs/` pelo caminho real da instalação do WHMCS.

---

## Configurações da Fila

No painel **Configurações**, as opções relacionadas à fila são:

| Configuração | Chave | Padrão | Descrição |
|-------------|-------|--------|-----------|
| Fila ativa | `queue_enabled` | `1` | Liga/desliga o processamento pelo cron |
| Limite por execução | `queue_limit_per_run` | `20` | Máx. de mensagens processadas por execução do cron |
| Intervalo entre envios | `queue_sleep_between_messages` | `2` | Segundos de pausa entre cada envio (evita flooding) |
| Máx. tentativas | `queue_max_attempts` | `3` | Tentativas antes de marcar como failed |
| Tempo de retry | `queue_retry_delay_minutes` | `30` | Minutos de espera antes de tentar novamente |

---

## Tentativas e Retry

Quando um envio falha:

1. O status muda para `waiting_retry`
2. O campo `scheduled_at` é atualizado com a hora atual + `queue_retry_delay_minutes`
3. Na próxima execução do cron, apenas itens com `scheduled_at <= NOW()` são processados
4. Ao atingir `max_attempts`, o status muda para `failed`

O erro de cada tentativa é registrado em:
- Campo `last_error` na fila
- Tabela `mod_notreve_whatsapp_attempts`

---

## Gerenciar a Fila pelo Painel

Em **Addons → Notreve WhatsApp → Fila**:

- Visualizar todos os itens com filtros
- Reprocessar manualmente um item específico
- Cancelar itens pendentes
- Enviar agora (ignora scheduled_at)
- Visualizar payload e mensagem
- Remover itens da fila

---

## Limpeza da Fila

O plugin não apaga automaticamente itens da fila sem configuração explícita.

Para limpar registros antigos:
- Use a opção de limpeza na tela de Fila/Logs
- Ou execute SQL diretamente:

```sql
DELETE FROM mod_notreve_whatsapp_queue
WHERE status IN ('sent', 'failed', 'cancelled')
AND created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);
```

> Atenção: a limpeza é irreversível. Mantenha o histórico pelo tempo necessário para auditoria.
