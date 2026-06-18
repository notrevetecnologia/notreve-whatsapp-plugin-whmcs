# Configuração

Este guia explica como configurar o plugin após a instalação.

---

## 1. Ativar o Plugin

1. Acesse **Addons → Notreve WhatsApp**
2. Clique em **Configurações**
3. Em **Plugin Ativo**, selecione **Sim**
4. Clique em **Salvar**

---

## 2. Cadastrar a Primeira Instância

Uma instância representa uma conexão/número WhatsApp vinculado à sua conta na Notreve WhatsApp API.

1. Acesse **Addons → Notreve WhatsApp → Instâncias**
2. Clique em **Nova Instância**
3. Preencha os campos:

| Campo | Descrição |
|-------|-----------|
| **Nome** | Nome identificador (ex: "Financeiro", "Suporte") |
| **URL base da API** | URL base fornecida pela Notreve WhatsApp API |
| **Token/API Key** | Token de autenticação fornecido pela sua conta |
| **ID da Instância** | Identificador da instância/conexão na API |
| **Número Remetente** | Número WhatsApp vinculado (se necessário) |
| **Ativo** | Sim/Não |
| **Prioridade** | Ordem de preferência (menor = maior prioridade) |

4. Clique em **Salvar**
5. Use o botão **Testar Conexão** para verificar se a instância está funcionando

### Como obter as credenciais

Acesse sua conta na Notreve WhatsApp API:
- Site comercial: [https://whatsapp.notreve.com.br](https://whatsapp.notreve.com.br)
- Documentação técnica: disponível no painel do cliente em [https://whatsapp.notreve.com.br](https://whatsapp.notreve.com.br)

---

## 3. Configurar a URL da API e Token

Cada instância possui sua própria URL da API e token. **Nenhuma URL ou token está fixo no código** — tudo é configurado pelo painel.

Campos por instância:
- **URL base da API:** ex: `https://api.seudominio.com/v1`
- **Token/API Key:** fornecido pela Notreve

> O token é mascarado na interface após salvo. Para alterá-lo, edite a instância e informe o novo token.

---

## 4. Configurações Gerais

Em **Configurações**, você pode ajustar:

| Configuração | Padrão | Descrição |
|-------------|--------|-----------|
| Plugin Ativo | Sim | Liga/desliga o plugin completamente |
| Modo Debug | Não | Registra informações extras nos logs |
| Fila Ativa | Sim | Ativa o processamento via cron |
| Limite por execução | 20 | Mensagens processadas por vez no cron |
| Intervalo entre envios | 2s | Pausa entre cada envio no cron |
| Máx. tentativas | 3 | Antes de marcar como falha definitiva |
| Tempo de retry | 30min | Intervalo antes de tentar novamente |
| Enviar PDF | Não | Anexar PDF da fatura no evento de cobrança |
| Enviar msg se PDF falhar | Sim | Envia só texto se o PDF não estiver disponível |
| DDI padrão | 55 | Código de país para números sem DDI |

---

## 5. Fazer um Envio de Teste

1. Acesse **Addons → Notreve WhatsApp → Teste**
2. Selecione a instância
3. Informe o número de telefone (com DDI, ex: `5527999999999`)
4. Digite a mensagem
5. Clique em **Enviar**

O resultado aparecerá na tela e será gravado nos logs.

---

## 6. Ativar Eventos

1. Acesse **Addons → Notreve WhatsApp → Configurações**
2. Na seção **Eventos**, ative/desative cada evento individualmente
3. Salve as alterações

Eventos disponíveis: fatura criada, fatura paga, lembrete, fatura vencida, ticket aberto, ticket respondido, senha alterada, cliente criado, pedido criado, pedido aprovado, serviço ativado, suspenso, reativado e cancelado.

---

## 7. Editar Templates

1. Acesse **Addons → Notreve WhatsApp → Templates**
2. Clique em **Editar** no evento desejado
3. Modifique a mensagem usando as variáveis disponíveis (ex: `{firstname}`, `{invoice_total}`)
4. Use **Pré-visualizar** para ver o resultado com dados de exemplo
5. Clique em **Salvar**

Para restaurar o template padrão, clique em **Restaurar Padrão**.

Veja todas as variáveis em: [templates.md](templates.md)

---

## 8. Habilitar Envio de PDF da Fatura

1. Acesse **Configurações**
2. Ative a opção **Enviar PDF da Fatura**
3. Configure se deve enviar somente mensagem caso o PDF não esteja disponível
4. Nos templates de fatura, ative **Enviar Anexo** para os eventos desejados

> O suporte a PDF depende da capacidade do WHMCS de gerar PDFs de faturas e da compatibilidade com o endpoint de envio de documentos da Notreve WhatsApp API.
