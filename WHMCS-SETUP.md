# Guia de Configuração — Notreve WhatsApp para WHMCS

Este guia cobre todo o processo de instalação e configuração do plugin, do zero até o primeiro envio.

---

## Índice

1. [Pré-requisitos](#1-pré-requisitos)
2. [Instalação](#2-instalação)
3. [Configurar Instância WhatsApp](#3-configurar-instância-whatsapp)
4. [Configurar Templates](#4-configurar-templates)
5. [Configurar Eventos](#5-configurar-eventos)
6. [Fila e Cron](#6-fila-e-cron)
7. [Recursos de Segurança](#7-recursos-de-segurança)
8. [Teste de Envio](#8-teste-de-envio)
9. [Desinstalação](#9-desinstalação)
10. [Solução de Problemas](#10-solução-de-problemas)

---

## 1. Pré-requisitos

| Requisito | Versão mínima | Observação |
|-----------|--------------|------------|
| WHMCS | 7.x | Recomendado 8.x |
| PHP | 7.4 | Com extensão cURL habilitada |
| Cron do WHMCS | — | Deve estar ativo no servidor |
| Acesso administrativo | — | FTP/SSH para copiar os arquivos |
| Notreve WhatsApp API | — | Conta ativa em [whatsapp.notreve.com.br](https://whatsapp.notreve.com.br) |

---

## 2. Instalação

### 2.1 Baixar o projeto

**Via Git:**

```bash
git clone https://github.com/notrevetecnologia/notreve-whatsapp-plugin-whmcs.git
```

**Via ZIP:**

Baixe o arquivo ZIP da [página de releases](https://github.com/notrevetecnologia/notreve-whatsapp-plugin-whmcs/releases) e descompacte localmente.

---

### 2.2 Copiar os arquivos para o WHMCS

Copie a pasta `notreve_whatsapp` para dentro do diretório de addons do seu WHMCS:

```bash
cp -r notreve-whatsapp-plugin-whmcs/modules/addons/notreve_whatsapp \
  /caminho/do/seu/whmcs/modules/addons/
```

A estrutura final deve ser:

```
seu-whmcs/
└── modules/
    └── addons/
        └── notreve_whatsapp/
            ├── notreve_whatsapp.php
            ├── hooks.php
            ├── cron.php
            ├── includes/
            ├── templates/
            ├── lang/
            └── migrations/
```

---

### 2.3 Permissões de arquivo

```bash
chmod -R 755 /caminho/do/seu/whmcs/modules/addons/notreve_whatsapp/
```

---

### 2.4 Ativar o módulo no WHMCS

1. Faça login no painel administrativo do WHMCS
2. Acesse **Setup → Addon Modules** (ou **Configuração → Módulos Addon**)
3. Localize **Notreve WhatsApp** na lista
4. Clique em **Activate** (Ativar)

O módulo cria automaticamente todas as tabelas necessárias no banco de dados.

---

### 2.5 Configurar permissões de acesso

Após ativar:

1. Clique em **Configure** ao lado do módulo
2. Selecione quais grupos de administradores terão acesso ao painel
3. Clique em **Save Changes**

---

### 2.6 Acessar o painel

Após a ativação, o menu aparecerá em:

**Addons → Notreve WhatsApp**

---

## 3. Configurar Instância WhatsApp

Uma instância representa uma conexão/número WhatsApp vinculado à sua conta na Notreve WhatsApp API.

### 3.1 Cadastrar a primeira instância

1. Acesse **Addons → Notreve WhatsApp → Instâncias**
2. Clique em **Nova Instância**
3. Preencha os campos:

| Campo | Descrição |
|-------|-----------|
| **Nome** | Nome identificador (ex: "Financeiro", "Suporte") |
| **URL base da API** | URL fornecida pela Notreve WhatsApp API |
| **Token/API Key** | Token de autenticação da sua conta |
| **ID da Instância** | Identificador da conexão na API |
| **Número Remetente** | Número WhatsApp vinculado (se exigido pela API) |
| **Ativo** | Sim/Não |
| **Prioridade** | Ordem de preferência (menor valor = maior prioridade) |

4. Clique em **Salvar**
5. Use o botão **Testar Conexão** para validar as credenciais

> Obtenha suas credenciais no painel do cliente em [whatsapp.notreve.com.br](https://whatsapp.notreve.com.br).

---

### 3.2 Múltiplas instâncias e balanceamento

Você pode cadastrar mais de uma instância para diferentes finalidades:

| Nome sugerido | Uso recomendado |
|--------------|-----------------|
| Financeiro | Faturas, pagamentos, cobranças |
| Suporte | Tickets e respostas ao suporte |
| Geral | Demais notificações |
| Backup | Fallback automático |

O `InstanceSelector` seleciona a instância com base em prioridade e peso. Se a instância preferencial falhar, o sistema tenta automaticamente a próxima disponível.

Para distribuir carga, configure o campo **Peso** em cada instância: uma instância com `weight = 2` recebe o dobro de mensagens em relação a `weight = 1`.

---

### 3.3 Limites por instância

| Campo | Descrição |
|-------|-----------|
| `minute_limit` | Máx. de mensagens por minuto (0 = sem limite) |
| `daily_limit` | Máx. de mensagens por dia (0 = sem limite) |

Quando todos os limites são atingidos, a mensagem aguarda na fila com status `waiting_retry` até o próximo ciclo do cron.

---

## 4. Configurar Templates

### 4.1 Editar um template

1. Acesse **Addons → Notreve WhatsApp → Templates**
2. Localize o evento desejado
3. Clique em **Editar**
4. Modifique a mensagem usando as variáveis disponíveis
5. Use **Pré-visualizar** para ver o resultado com dados de exemplo
6. Clique em **Salvar**

Para voltar ao template original, clique em **Restaurar Padrão**.

---

### 4.2 Variáveis disponíveis

**Dados do cliente**

| Variável | Descrição |
|----------|-----------|
| `{client_id}` | ID do cliente no WHMCS |
| `{firstname}` | Primeiro nome |
| `{lastname}` | Sobrenome |
| `{companyname}` | Nome da empresa |
| `{email}` | E-mail do cliente |
| `{phone}` | Telefone do cliente |

**Dados de fatura**

| Variável | Descrição |
|----------|-----------|
| `{invoice_id}` | Número da fatura |
| `{invoice_total}` | Valor total |
| `{invoice_due_date}` | Data de vencimento |
| `{invoice_status}` | Status da fatura |
| `{invoice_url}` | Link direto para a fatura |

**Dados de ticket**

| Variável | Descrição |
|----------|-----------|
| `{ticket_id}` | Número do ticket |
| `{ticket_subject}` | Assunto do ticket |
| `{ticket_status}` | Status atual do ticket |

**Dados de serviço e pedido**

| Variável | Descrição |
|----------|-----------|
| `{service_id}` | ID do serviço |
| `{service_product}` | Nome do produto/serviço |
| `{order_id}` | Número do pedido |
| `{date}` | Data atual |
| `{time}` | Hora atual |

---

### 4.3 Instância preferencial por template

Ao editar um template, você pode definir uma instância preferencial para aquele evento:

**Templates → Editar → Instância preferencial**

Quando o evento for disparado, o sistema utilizará essa instância com prioridade. Se ela estiver indisponível, o fallback automático entra em ação.

---

### 4.4 Boas práticas

- Use poucos emojis — um ou dois por mensagem é suficiente
- Seja objetivo — inclua apenas as informações essenciais
- Mantenha links seguros — certifique-se de que seu WHMCS usa HTTPS
- Use tom profissional e cordial

---

## 5. Configurar Eventos

### 5.1 Ativar ou desativar eventos

1. Acesse **Addons → Notreve WhatsApp → Configurações**
2. Localize a seção **Eventos**
3. Ative ou desative cada evento individualmente
4. Clique em **Salvar**

---

### 5.2 Eventos disponíveis

| Evento | Descrição |
|--------|-----------|
| `invoice_created` | Fatura criada |
| `invoice_paid` | Fatura paga |
| `invoice_payment_reminder` | Lembrete de vencimento |
| `invoice_overdue` | Fatura vencida |
| `ticket_opened` | Ticket aberto |
| `ticket_reply` | Ticket respondido pelo suporte |
| `password_changed` | Senha alterada |
| `client_created` | Cliente criado |
| `order_created` | Pedido criado |
| `order_accepted` | Pedido aprovado |
| `service_activated` | Serviço ativado |
| `service_suspended` | Serviço suspenso |
| `service_unsuspended` | Serviço reativado |
| `service_terminated` | Serviço cancelado |

> O plugin usa o hook do WHMCS para capturar o evento e inserir a mensagem na fila. O envio real acontece quando o cron processa os itens pendentes.

---

### 5.3 Configurações gerais

Em **Addons → Notreve WhatsApp → Configurações**, ajuste as opções globais:

| Configuração | Padrão | Descrição |
|-------------|--------|-----------|
| Plugin Ativo | Sim | Liga/desliga o plugin completamente |
| Modo Debug | Não | Registra informações extras nos logs |
| Fila Ativa | Sim | Ativa o processamento via cron |
| Limite por execução | 20 | Mensagens processadas por execução do cron |
| Intervalo entre envios | 2s | Pausa entre cada envio (evita flooding) |
| Máx. tentativas | 3 | Antes de marcar como falha definitiva |
| Tempo de retry | 30min | Intervalo antes de tentar novamente |
| Enviar PDF | Não | Anexar PDF da fatura nos eventos de cobrança |
| Enviar msg se PDF falhar | Sim | Envia somente texto se o PDF não estiver disponível |
| DDI padrão | 55 | Código de país para números sem DDI |

---

## 6. Fila e Cron

### 6.1 Como funciona a fila

Quando um evento ocorre no WHMCS, o hook insere um registro na fila. O envio real acontece quando o cron processa os itens pendentes.

**Vantagens:**
- Envios não bloqueiam o fluxo do WHMCS
- Retry automático em caso de falha
- Controle de limites por instância
- Histórico completo de tentativas
- Resistência a instabilidades da API

---

### 6.2 Status da fila

| Status | Descrição |
|--------|-----------|
| `pending` | Aguardando processamento |
| `processing` | Sendo processado pelo cron neste momento |
| `sent` | Enviado com sucesso |
| `failed` | Falhou e excedeu o máximo de tentativas |
| `cancelled` | Cancelado manualmente |
| `waiting_retry` | Falhou, aguardando próxima tentativa |

---

### 6.3 Cron do WHMCS (recomendado)

**Nenhuma configuração extra é necessária.**

O plugin usa o hook `AfterCronJob` do próprio WHMCS para processar a fila automaticamente. Basta que o cron padrão do WHMCS já esteja configurado no servidor:

```
*/5 * * * * php /caminho/do/whmcs/cron.php
```

O plugin não precisa de nenhuma entrada adicional no crontab.

---

### 6.4 Cron standalone (opcional)

Se preferir executar o processamento da fila de forma independente:

```bash
# Sem saída (modo silencioso)
*/5 * * * * php /caminho/completo/whmcs/modules/addons/notreve_whatsapp/cron.php >> /dev/null 2>&1

# Com log (útil para debug)
*/5 * * * * php /caminho/completo/whmcs/modules/addons/notreve_whatsapp/cron.php >> /var/log/notreve_whatsapp_cron.log 2>&1
```

> Substitua `/caminho/completo/whmcs/` pelo caminho real da sua instalação.

---

### 6.5 Retry automático

Quando um envio falha:

1. O status muda para `waiting_retry`
2. O campo `scheduled_at` é atualizado com `NOW() + retry_delay`
3. Na próxima execução do cron, apenas itens com `scheduled_at <= NOW()` são processados
4. Ao atingir `max_attempts`, o status muda para `failed`

---

### 6.6 Gerenciar a fila pelo painel

Em **Addons → Notreve WhatsApp → Fila** você pode:

- Visualizar todos os itens com filtros por status
- Reprocessar manualmente um item específico
- Cancelar itens pendentes
- Enviar agora (ignora o `scheduled_at`)
- Visualizar payload e mensagem
- Remover itens da fila

---

### 6.7 Limpeza da fila

Para remover registros antigos manualmente:

```sql
DELETE FROM mod_notreve_whatsapp_queue
WHERE status IN ('sent', 'failed', 'cancelled')
AND created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);
```

> A limpeza é irreversível. Mantenha o histórico pelo tempo necessário para auditoria.

---

## 7. Recursos de Segurança

### 7.1 SecureAutoLogin

O **SecureAutoLogin** permite que o cliente acesse sua área no WHMCS sem precisar digitar senha.

**Como funciona:**

1. Um link de acesso temporário é gerado automaticamente
2. O link é enviado por WhatsApp no momento do evento
3. O cliente clica e entra direto na conta — sem senha
4. O token é de **uso único** e expira em **72 horas**

**Casos de uso:**
- Envio da fatura com acesso direto para pagamento
- Notificações de serviço com link de acesso imediato
- Qualquer evento onde você queira facilitar o login do cliente

---

### 7.2 Verificação de número

O plugin permite confirmar que o WhatsApp cadastrado no perfil pertence de fato ao cliente.

**Dois métodos disponíveis:**

| Método | Descrição |
|--------|-----------|
| Código de 6 dígitos | Enviado por WhatsApp; cliente digita no portal |
| Link de confirmação | Enviado por WhatsApp; cliente clica para confirmar |

**Proteção contra força bruta:**
- Bloqueio temporário após múltiplas tentativas incorretas
- Tokens expiram após uso ou por tempo limite

---

### 7.3 Widget no perfil do cliente

Um widget é exibido diretamente no perfil do cliente no painel administrativo do WHMCS, com botões de ação rápida:

- Enviar mensagem manual
- Iniciar verificação de número
- Gerar link de SecureAutoLogin

---

### 7.4 Boas práticas de segurança

- Mantenha o token da API rotacionado periodicamente
- Use sempre HTTPS na URL base da API
- Ative o **Modo Debug** apenas temporariamente (os logs devem ser limpos regularmente)
- O token nunca é gravado em logs — o `SecurityHelper.php` mascara tokens em qualquer saída
- Restrinja o acesso ao painel administrativo do WHMCS por IP, se possível
- Consulte a [política de segurança](SECURITY.md) para relatar vulnerabilidades

---

## 8. Teste de Envio

### 8.1 Enviar mensagem de teste pelo painel

1. Acesse **Addons → Notreve WhatsApp → Teste**
2. Selecione a instância
3. Informe o número de telefone com DDI (ex: `5527999999999`)
4. Digite a mensagem de teste
5. Clique em **Enviar**

O resultado é exibido na tela e gravado nos logs.

---

### 8.2 Testar conexão de uma instância

1. Acesse **Addons → Notreve WhatsApp → Instâncias**
2. Clique em **Testar Conexão** — verifica se a API responde
3. Clique em **Enviar Teste** — envia uma mensagem real de teste

---

### 8.3 Verificar os logs

Em **Addons → Notreve WhatsApp → Logs** você visualiza:

- Status HTTP de cada requisição
- Resposta bruta da API
- Instância utilizada
- Evento que gerou o envio
- Timestamp e número de destino

---

## 9. Desinstalação

### 9.1 Desativar o módulo

1. Acesse **Setup → Addon Modules**
2. Clique em **Deactivate** ao lado de Notreve WhatsApp

> **Atenção:** a desativação **não remove** as tabelas do banco de dados. Os dados históricos são preservados.

---

### 9.2 Remover completamente (irreversível)

Para apagar todas as tabelas e dados do plugin, execute o script de desinstalação diretamente no banco de dados:

```bash
mysql -u usuario -p nome_do_banco < /caminho/whmcs/modules/addons/notreve_whatsapp/migrations/uninstall.sql
```

> Isso apagará **todo o histórico** de mensagens, logs, configurações e instâncias cadastradas. Esta operação é **irreversível**.

---

### 9.3 Remover os arquivos

Após executar o script de desinstalação:

```bash
rm -rf /caminho/do/seu/whmcs/modules/addons/notreve_whatsapp/
```

---

## 10. Solução de Problemas

| Problema | Possível causa | Solução |
|----------|---------------|---------|
| Plugin não aparece no menu Addons | Módulo não ativado | Acesse Setup → Addon Modules e ative o módulo |
| Mensagens não são enviadas | Fila desativada ou cron parado | Verifique se Plugin Ativo = Sim e se o cron do WHMCS está rodando |
| Erro de conexão na instância | Token ou URL incorretos | Edite a instância e use Testar Conexão para validar as credenciais |
| Mensagens com status `failed` | API indisponível ou limite atingido | Verifique os logs para ver o erro; reprocesse pelo painel após corrigir |
| Número inválido nos logs | DDI ausente ou formato incorreto | Configure o DDI padrão (ex: 55) nas Configurações; use formato `5527999999999` |
| PDF não é enviado | Geração de PDF desativada no WHMCS | Ative Enviar PDF nas Configurações; habilite Enviar Anexo no template da fatura |
| Muitas tentativas simultâneas | `queue_limit_per_run` muito alto | Reduza o limite por execução e aumente o intervalo entre envios |
| Token exposto nos logs | Versão antiga ou log externo | Atualize o plugin; o `SecurityHelper.php` mascara tokens em todas as saídas internas |
| Cron não processa a fila | Hook AfterCronJob não disparando | Verifique se o cron padrão do WHMCS está ativo; como alternativa, use o cron.php standalone |
| Módulo sumiu após atualização do WHMCS | Permissões alteradas | Execute `chmod -R 755` na pasta do plugin e reative o módulo |

---

Para suporte adicional, abra uma issue em:  
[github.com/notrevetecnologia/notreve-whatsapp-plugin-whmcs/issues](https://github.com/notrevetecnologia/notreve-whatsapp-plugin-whmcs/issues)

© 2025 [Notreve Tecnologia LTDA](https://notreve.com.br) — Todos os direitos reservados.
