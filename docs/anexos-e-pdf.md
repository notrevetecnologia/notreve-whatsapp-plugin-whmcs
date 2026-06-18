# Anexos e PDF de Fatura

---

## Como Funciona o Envio de PDF

O plugin pode enviar o PDF da fatura junto com a mensagem WhatsApp nos eventos relacionados a cobranças.

O fluxo é:

1. O evento de fatura é capturado pelo hook
2. `InvoicePdfService` tenta localizar ou gerar o PDF da fatura
3. `AttachmentService` valida o arquivo (caminho, extensão, tamanho)
4. O `ApiClient` envia o documento via endpoint de documento da API
5. Se o PDF não estiver disponível, o comportamento depende da configuração

---

## Quando Anexar a Fatura

O envio de PDF pode ser configurado:

1. **Globalmente** (Configurações → Enviar PDF da Fatura: Sim/Não)
2. **Por template** (Templates → Editar → Enviar Anexo: Sim/Não)

A configuração do template tem precedência sobre a global.

Eventos onde o envio de PDF faz sentido:
- `invoice_created`
- `invoice_payment_reminder`
- `invoice_overdue`

---

## O Que Acontece se o PDF Não Estiver Disponível

Se o PDF não puder ser gerado ou localizado:

1. Um aviso é registrado nos logs
2. O comportamento depende da configuração:

| Configuração | Comportamento |
|-------------|---------------|
| **Enviar mensagem mesmo se PDF falhar: Sim** | Envia somente o texto da mensagem |
| **Enviar mensagem mesmo se PDF falhar: Não** | Cancela o envio e registra erro |

Recomendamos manter **Sim** para evitar que falhas no PDF bloqueiem as notificações.

---

## Como Configurar Mensagem + PDF

1. Ative **Enviar PDF da Fatura** nas Configurações gerais
2. No template do evento desejado, ative **Enviar Anexo**
3. Configure o nome padrão do arquivo (ex: `fatura-{invoice_id}.pdf`)

---

## Como Enviar Somente Mensagem

Para um evento específico sem PDF:
- Acesse o template do evento
- Desative **Enviar Anexo**

Para desativar PDF globalmente:
- Configurações → Enviar PDF da Fatura → Não

---

## AttachmentService.php

Responsável por validar e preparar arquivos antes do envio.

Validações realizadas:
- Caminho do arquivo existe e é legível
- Extensão permitida (ex: `.pdf`, `.jpg`, `.png`)
- Tamanho dentro do limite configurado
- Retorna metadados (nome, tamanho, MIME type)

---

## InvoicePdfService.php

Responsável por localizar ou gerar o PDF da fatura.

Comportamento:
- Verifica se o WHMCS tem o PDF da fatura disponível
- Tenta gerar via funções nativas do WHMCS
- Retorna o caminho local do arquivo ou URL temporária
- Registra aviso/erro se não conseguir preparar o PDF
- **Não expõe o arquivo publicamente sem proteção**

> A geração de PDF depende da versão e configuração do WHMCS. Em algumas versões, o PDF só está disponível após o pagamento ou após a geração manual.

---

## Segurança dos Arquivos

- PDFs gerados não ficam em diretório público
- Acesso ao arquivo é feito somente durante o envio
- Após o envio, o arquivo temporário pode ser removido
- Nenhum link público para o PDF é exposto sem proteção

---

## Compatibilidade com a API

O endpoint de envio de documentos depende da Notreve WhatsApp API.

Consulte a documentação técnica no painel do cliente em [https://whatsapp.notreve.com.br](https://whatsapp.notreve.com.br).

O método `sendDocument()` do `ApiClient.php` está preparado para envio de arquivos. Ajuste o endpoint conforme a documentação da sua conta.
