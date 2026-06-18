# Arquitetura do Plugin

---

## Visão Geral

O plugin segue uma arquitetura em camadas que garante desacoplamento entre os eventos do WHMCS e o envio real das mensagens.

```
WHMCS (evento ocorre)
       ↓
  hooks.php (captura o evento)
       ↓
  MessageService (prepara os dados)
       ↓
  TemplateParser (renderiza a mensagem)
       ↓
  PhoneHelper (normaliza o telefone)
       ↓
  QueueService (insere na fila local)
       ↓
  [banco de dados: mod_notreve_whatsapp_queue]
       ↓
  cron.php (processa periodicamente)
       ↓
  QueueWorker (coordena o processamento)
       ↓
  InstanceSelector (escolhe a instância)
       ↓
  ApiClient (faz o envio HTTP)
       ↓
  Notreve WhatsApp API
       ↓
  LogService (registra resultado)
       ↓
  [banco de dados: logs + attempts]
```

---

## Por Que Não Enviar Diretamente no Hook?

Enviar diretamente no hook do WHMCS traria os seguintes problemas:

1. **Risco ao fluxo do WHMCS:** Se a API estiver lenta ou offline, o hook poderia travar ou quebrar a operação do WHMCS (ex: criar fatura ficaria lento).

2. **Sem retry:** Se a API falhar, a mensagem seria perdida sem possibilidade de reenvio.

3. **Sem controle de limites:** Picos de eventos (ex: faturamento em massa) disparariam muitas requisições simultâneas para a API.

4. **Sem balanceamento:** Não seria possível distribuir entre instâncias de forma eficiente.

**A fila garante:** envio confiável, retry automático, respeito a limites e histórico completo.

---

## Estrutura de Arquivos

```
modules/addons/notreve_whatsapp/
├── notreve_whatsapp.php   # Entry point do Addon Module
├── hooks.php              # Registro de hooks do WHMCS
├── cron.php               # Processador da fila (CLI)
├── whmcs.json             # Metadados do módulo
├── includes/
│   ├── ApiClient.php        # Comunicação com a API (único ponto de cURL)
│   ├── Installer.php        # Instala/desinstala tabelas
│   ├── MessageService.php   # Prepara e enfileira mensagens
│   ├── TemplateParser.php   # Substitui variáveis nos templates
│   ├── QueueService.php     # CRUD da fila
│   ├── QueueWorker.php      # Processa itens da fila
│   ├── LogService.php       # Grava logs e tentativas
│   ├── SettingsService.php  # Lê/grava configurações
│   ├── InstanceService.php  # CRUD de instâncias
│   ├── InstanceSelector.php # Seleciona instância para envio
│   ├── AttachmentService.php  # Gerencia anexos
│   ├── InvoicePdfService.php  # Localiza/gera PDF de faturas
│   ├── PhoneHelper.php      # Normaliza números de telefone
│   ├── SecurityHelper.php   # Sanitização e segurança
│   └── Helpers.php          # Funções utilitárias gerais
├── templates/             # Templates Smarty da interface admin
├── lang/                  # Arquivos de idioma
└── migrations/            # SQL de instalação e desinstalação
```

---

## Responsabilidades de Cada Classe

| Classe | Responsabilidade |
|--------|-----------------|
| `ApiClient` | Único ponto de comunicação com a API via cURL |
| `MessageService` | Orquestra a preparação e enfileiramento |
| `TemplateParser` | Substitui variáveis `{var}` no template |
| `QueueService` | Insert, update, select na fila |
| `QueueWorker` | Loop principal do cron, coordena envio |
| `InstanceSelector` | Escolhe melhor instância disponível |
| `LogService` | Grava logs e tentativas |
| `SettingsService` | Acesso às configurações do plugin |
| `InstanceService` | CRUD das instâncias cadastradas |
| `PhoneHelper` | Normaliza e valida telefone |
| `SecurityHelper` | Mascara tokens, sanitiza output |
| `AttachmentService` | Valida e prepara arquivos para envio |
| `InvoicePdfService` | Localiza ou gera PDF de fatura do WHMCS |
| `Installer` | Cria e remove tabelas do banco |

---

## Tabelas do Banco de Dados

| Tabela | Uso |
|--------|-----|
| `mod_notreve_whatsapp_settings` | Configurações gerais |
| `mod_notreve_whatsapp_instances` | Instâncias/conexões cadastradas |
| `mod_notreve_whatsapp_templates` | Templates de mensagens por evento |
| `mod_notreve_whatsapp_queue` | Fila de mensagens pendentes |
| `mod_notreve_whatsapp_logs` | Registro de envios realizados |
| `mod_notreve_whatsapp_attempts` | Histórico de tentativas por item |
| `mod_notreve_whatsapp_client_preferences` | Preferências por cliente |

---

## Princípios de Design

- **Separação de responsabilidades:** cada classe tem uma função clara
- **Sem cURL espalhado:** toda comunicação HTTP passa pelo `ApiClient`
- **Sem credenciais no código:** tudo configurável pelo painel
- **Sem URL fixa:** a URL da API é por instância
- **Resiliente a falhas externas:** try/catch em todos os pontos críticos
- **Compatível com WHMCS:** usa Capsule/funções nativas do WHMCS
- **Sem Composer obrigatório:** funciona standalone na v0.1.0
