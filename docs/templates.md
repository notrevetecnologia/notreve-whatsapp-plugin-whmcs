# Templates de Mensagens

O plugin permite editar os templates de mensagem de cada evento pelo painel administrativo.

---

## Variáveis Disponíveis

Use estas variáveis nos templates. Elas serão substituídas pelos dados reais no momento do envio.

### Dados do Cliente

| Variável | Descrição |
|----------|-----------|
| `{client_id}` | ID do cliente no WHMCS |
| `{firstname}` | Primeiro nome |
| `{lastname}` | Sobrenome |
| `{companyname}` | Nome da empresa |
| `{email}` | E-mail do cliente |
| `{phone}` | Telefone do cliente |

### Dados de Fatura

| Variável | Descrição |
|----------|-----------|
| `{invoice_id}` | Número da fatura |
| `{invoice_total}` | Valor total da fatura |
| `{invoice_due_date}` | Data de vencimento |
| `{invoice_status}` | Status da fatura |
| `{invoice_url}` | Link direto para a fatura |

### Dados de Ticket

| Variável | Descrição |
|----------|-----------|
| `{ticket_id}` | Número do ticket |
| `{ticket_subject}` | Assunto do ticket |
| `{ticket_status}` | Status atual do ticket |

### Dados de Serviço

| Variável | Descrição |
|----------|-----------|
| `{service_id}` | ID do serviço |
| `{service_product}` | Nome do produto/serviço |

### Dados de Pedido

| Variável | Descrição |
|----------|-----------|
| `{order_id}` | Número do pedido |

### Data e Hora

| Variável | Descrição |
|----------|-----------|
| `{date}` | Data atual |
| `{time}` | Hora atual |

---

## Como Editar Templates

1. Acesse **Addons → Notreve WhatsApp → Templates**
2. Localize o evento desejado
3. Clique em **Editar**
4. Modifique a mensagem
5. Use o botão **Pré-visualizar** para ver com dados de exemplo
6. Clique em **Salvar**

---

## Como Restaurar o Template Padrão

Se precisar voltar ao template original:

1. Edite o template desejado
2. Clique em **Restaurar Padrão**
3. Confirme a operação

---

## Boas Práticas para Mensagens WhatsApp

### Use poucos emojis
Use emojis com moderação. Um ou dois por mensagem é suficiente. Excesso deixa a mensagem com aparência de spam.

### Seja objetivo
Mensagens longas têm menor taxa de leitura. Inclua apenas o essencial.

### Destaque as informações importantes
Use símbolos como `➡️` ou `•` para destacar dados como valor, vencimento e número da fatura.

### Evite maiúsculas excessivas
Maiúsculas em excesso podem dar impressão de urgência ou agressividade.

### Não inclua links suspeitos
Se for incluir um link (`{invoice_url}`), certifique-se de que seu WHMCS usa HTTPS.

### Tom profissional
Mantenha um tom cordial e profissional. Evite linguagem informal em excesso.

---

## Exemplos de Templates

### Fatura criada
```
Olá, {firstname}!

🧾 Nova cobrança gerada.

➡️ Valor: R$ {invoice_total}
➡️ Vencimento: {invoice_due_date}
➡️ Fatura: #{invoice_id}

A fatura segue em anexo para conferência e pagamento.

Se precisar de qualquer informação adicional ou tiver dúvidas, é só responder esta mensagem.
```

### Pagamento confirmado
```
Olá, {firstname}!

✅ Pagamento confirmado.

Informamos que seu pagamento foi confirmado com sucesso.

➡️ Valor: R$ {invoice_total}
➡️ Fatura: #{invoice_id}

Agradecemos a sua confiança.
```

Veja mais exemplos em: [../examples/](../examples/)
