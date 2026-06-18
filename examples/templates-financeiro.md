# Exemplos de Templates — Financeiro

Templates sugeridos para eventos financeiros.

---

## Fatura Criada

```
Olá, {firstname}!

🧾 Nova cobrança gerada.

➡️ Valor: R$ {invoice_total}
➡️ Vencimento: {invoice_due_date}
➡️ Fatura: #{invoice_id}

A fatura segue em anexo para conferência e pagamento.

Se precisar de qualquer informação adicional ou tiver dúvidas, é só responder esta mensagem.
```

---

## Lembrete de Vencimento

```
Olá, {firstname}!

⏰ Lembrete de fatura.

Passando para avisar que sua fatura vencerá nos próximos dias.

➡️ Valor: R$ {invoice_total}
➡️ Vencimento: {invoice_due_date}
➡️ Fatura: #{invoice_id}

Para evitar qualquer interrupção nos serviços, recomendamos que o pagamento seja realizado até a data de vencimento.

Se já efetuou o pagamento, por favor desconsidere esta mensagem.
```

---

## Fatura Vencida

```
Olá, {firstname}!

⚠️ Fatura vencida.

Identificamos que sua fatura #{invoice_id} está vencida.

➡️ Valor: R$ {invoice_total}
➡️ Vencimento: {invoice_due_date}

Para evitar bloqueios ou interrupções, regularize o pagamento assim que possível.

Se já efetuou o pagamento, por favor desconsidere esta mensagem.
```

---

## Pagamento Confirmado

```
Olá, {firstname}!

✅ Pagamento confirmado.

Informamos que seu pagamento foi confirmado com sucesso.

➡️ Valor: R$ {invoice_total}
➡️ Fatura: #{invoice_id}

Agradecemos a sua confiança.
```

---

## Variações de Tom

### Tom mais informal (para empresas com perfil mais descontraído)

```
Oi, {firstname}! 👋

Sua fatura #{invoice_id} no valor de R$ {invoice_total} foi gerada com vencimento em {invoice_due_date}.

Qualquer dúvida é só falar aqui!
```

### Tom mais formal (para empresas B2B)

```
Prezado(a) {firstname},

Informamos que a fatura #{invoice_id} no valor de R$ {invoice_total} foi gerada com vencimento em {invoice_due_date}.

Solicitamos a gentileza de efetuar o pagamento até a data de vencimento para evitar interrupções nos serviços contratados.

Atenciosamente,
Equipe Financeira
```
