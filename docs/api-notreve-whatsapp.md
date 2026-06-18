# API Notreve WhatsApp

---

## Sobre a Integração

Este plugin se integra exclusivamente com a **Notreve WhatsApp API**.

Para usar o plugin, você precisa de uma conta ativa na Notreve WhatsApp API.

- Site comercial: [https://whatsapp.notreve.com.br](https://whatsapp.notreve.com.br)
- Documentação técnica: disponível no painel do cliente em [https://whatsapp.notreve.com.br](https://whatsapp.notreve.com.br)

---

## URL Configurável

**Não há nenhuma URL da API fixa no código do plugin.**

A URL base da API é configurada por instância, no painel:

**Addons → Notreve WhatsApp → Instâncias → (editar instância) → URL base da API**

Isso permite:
- Usar URLs diferentes por ambiente (produção, homologação)
- Suportar múltiplas instâncias com endpoints distintos
- Atualizar a URL sem alterar nenhum arquivo de código

---

## Autenticação

A autenticação é feita via **token/API Key**, configurado por instância.

O token é enviado no cabeçalho HTTP de cada requisição. O plugin gerencia isso automaticamente via `ApiClient.php`.

**O token nunca é gravado em logs.**

---

## ApiClient.php

Toda a comunicação com a API é centralizada em:

```
modules/addons/notreve_whatsapp/includes/ApiClient.php
```

### Métodos disponíveis

| Método | Descrição |
|--------|-----------|
| `sendText($phone, $message, $options)` | Envia mensagem de texto |
| `sendDocument($phone, $file, $caption, $options)` | Envia documento/PDF |
| `sendMessage($phone, $message, $options)` | Método genérico de envio |
| `testConnection()` | Testa a conexão com a instância |
| `request($method, $endpoint, $payload, $headers)` | Requisição HTTP genérica |

### Retorno padronizado

Todos os métodos retornam um array com a seguinte estrutura:

```php
[
    'success'       => true,    // bool
    'http_code'     => 200,     // int
    'response_body' => '...',   // string (JSON bruto)
    'error_message' => null,    // string|null
    'raw'           => []       // array decodificado
]
```

---

## Adaptando os Endpoints

Os endpoints específicos da API estão comentados em `ApiClient.php` para facilitar adaptação.

Consulte a documentação técnica no painel do cliente em [https://whatsapp.notreve.com.br](https://whatsapp.notreve.com.br).

Se os endpoints mudarem em uma versão futura da API, edite apenas o `ApiClient.php`.

---

## Timeouts e Configurações HTTP

O `ApiClient.php` usa as seguintes configurações padrão:

- **Timeout:** 15 segundos por requisição
- **Verificação SSL:** habilitada por padrão
- **Content-Type:** `application/json`
- **Método:** POST para envio, GET para status

Essas configurações podem ser ajustadas no próprio `ApiClient.php`.

---

## Segurança na Comunicação

- O token é enviado apenas via cabeçalho HTTP
- O token **nunca** aparece em logs ou no `response_body` salvo no banco
- A comunicação exige HTTPS — use sempre URLs com `https://`
- O `SecurityHelper.php` mascara tokens em qualquer saída

---

## Não Tenho Conta na API

Se você ainda não tem acesso à Notreve WhatsApp API:

Acesse [https://whatsapp.notreve.com.br](https://whatsapp.notreve.com.br) para conhecer os planos e contratar o serviço.
