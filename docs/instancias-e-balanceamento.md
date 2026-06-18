# Instâncias e Balanceamento

---

## O Que São Instâncias

Uma instância representa uma **conexão/número WhatsApp** vinculado à sua conta na Notreve WhatsApp API.

Cada instância tem sua própria URL da API, token e configurações. Você pode ter várias instâncias para:

- Separar envios por tipo (financeiro, suporte, geral)
- Distribuir carga de envio
- Ter fallback caso uma conexão caia
- Usar números diferentes para departamentos diferentes

---

## Como Cadastrar Múltiplas Instâncias

1. Acesse **Addons → Notreve WhatsApp → Instâncias**
2. Clique em **Nova Instância**
3. Preencha os dados da instância
4. Salve e repita para cada instância

Exemplos de instâncias:

| Nome | Uso sugerido |
|------|-------------|
| Financeiro | Faturas, pagamentos, cobranças |
| Suporte | Tickets, respostas ao suporte |
| Geral | Demais notificações |
| Backup | Fallback geral |

---

## Usando uma Instância por Evento

Ao editar um template, você pode definir uma **instância preferencial** para aquele evento:

**Templates → Editar template → Instância preferencial**

Quando o cron processar a mensagem desse evento, tentará usar a instância configurada primeiro.

---

## Fallback Automático

Se a instância preferencial falhar durante o envio, o `InstanceSelector` tenta automaticamente a próxima instância disponível, respeitando:

1. Instâncias ativas (`enabled = 1`)
2. Ordem de prioridade (menor valor = maior prioridade)
3. Eventos permitidos na instância (`allowed_events`)
4. Limites de envio (minuto e diário)

Se nenhuma instância estiver disponível, a mensagem permanece na fila com status `waiting_retry`.

---

## Balanceamento Entre Instâncias

O `InstanceSelector` distribui os envios entre instâncias ativas usando **peso** (`weight`):

- Instância com `weight = 2` recebe o dobro de mensagens em relação a `weight = 1`
- A seleção respeita a prioridade antes de aplicar o balanceamento por peso
- Instâncias que atingiram o limite por minuto ou diário são descartadas da seleção temporariamente

---

## Limites por Instância

Cada instância pode ter limites configurados:

| Campo | Descrição |
|-------|-----------|
| `minute_limit` | Máx. de mensagens por minuto (0 = sem limite) |
| `daily_limit` | Máx. de mensagens por dia (0 = sem limite) |

O `InstanceSelector` verifica esses limites consultando a tabela de logs antes de selecionar uma instância.

Se todos os limites forem atingidos:
- A mensagem fica com status `waiting_retry`
- Na próxima execução do cron, os limites são rechecados

---

## Eventos Permitidos por Instância

Você pode restringir quais tipos de evento cada instância processa:

**Instâncias → Editar → Eventos permitidos**

Exemplos:
- Instância "Financeiro": `invoice_created,invoice_paid,invoice_overdue`
- Instância "Suporte": `ticket_opened,ticket_reply`
- Instância "Geral": todos os eventos

Deixar em branco = aceita todos os eventos.

---

## Desativar uma Instância

Para desativar temporariamente uma instância sem excluí-la:

**Instâncias → Editar → Ativo → Não → Salvar**

Instâncias inativas não são consideradas pelo `InstanceSelector`.

---

## Testar uma Instância

1. Acesse **Instâncias**
2. Clique em **Testar Conexão** — verifica se a API responde
3. Clique em **Enviar Teste** — envia uma mensagem de teste real

Os resultados do teste são exibidos na tela e gravados nos logs.

---

## Evitar Sobrecarga

Para evitar sobrecarregar uma conexão:

1. Configure `minute_limit` adequado ao plano da API
2. Configure `daily_limit` se necessário
3. Use múltiplas instâncias com balanceamento por peso
4. Ajuste `queue_sleep_between_messages` no cron para reduzir a velocidade de envio
