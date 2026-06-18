# Instalação

## Requisitos

- WHMCS 7.x ou superior (recomendado 8.x)
- PHP 7.4 ou superior com extensão cURL habilitada
- Acesso FTP/SSH ao servidor
- Acesso ao painel administrativo do WHMCS
- Acesso à Notreve WhatsApp API

---

## 1. Baixar o Projeto

**Via Git:**
```bash
git clone https://github.com/notrevetecnologia/notreve-whatsapp-plugin-whmcs.git
```

**Via Download:**
Baixe o arquivo ZIP da [página de releases](https://github.com/notrevetecnologia/notreve-whatsapp-plugin-whmcs/releases) e descompacte.

---

## 2. Copiar os Arquivos para o WHMCS

Copie a pasta `modules/addons/notreve_whatsapp/` para dentro da sua instalação do WHMCS:

```
/caminho/do/seu/whmcs/modules/addons/notreve_whatsapp/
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

## 3. Permissões de Arquivo

Verifique que o servidor web tem permissão de leitura nos arquivos do plugin:

```bash
chmod -R 755 /caminho/whmcs/modules/addons/notreve_whatsapp/
```

---

## 4. Ativar o Módulo no WHMCS

1. Faça login no painel administrativo do WHMCS
2. Acesse: **Setup → Addon Modules** (ou **Configuração → Módulos Addon**)
3. Localize **Notreve WhatsApp** na lista
4. Clique em **Activate** (Ativar)

O módulo irá criar automaticamente as tabelas necessárias no banco de dados.

---

## 5. Configurar Permissões de Acesso

Após ativar:

1. Clique em **Configure** (Configurar) ao lado do módulo
2. Selecione quais grupos de administradores terão acesso ao painel do plugin
3. Clique em **Save Changes**

---

## 6. Acessar o Painel do Plugin

Após a ativação, o menu aparecerá em:

**Addons → Notreve WhatsApp**

---

## 7. Cron — Nenhuma configuração extra necessária

O plugin processa a fila automaticamente usando o hook `AfterCronJob` do próprio WHMCS.

**Basta que o cron padrão do WHMCS já esteja ativo** no servidor (o que é obrigatório para o WHMCS funcionar normalmente):

```
*/5 * * * * php /caminho/do/whmcs/cron.php
```

Nenhuma entrada adicional no crontab é necessária para o plugin.

---

## 8. Próximos Passos

Após a instalação, configure:

1. Acesse **Addons → Notreve WhatsApp → Configurações**
2. Ative o plugin
3. Cadastre sua primeira instância/conexão WhatsApp
4. Ative os eventos desejados
5. Configure os templates
6. Faça um envio de teste

Veja o guia completo de configuração em: [configuracao.md](configuracao.md)

---

## Desinstalação

Para desinstalar o plugin:

1. Acesse **Setup → Addon Modules**
2. Clique em **Deactivate** ao lado de Notreve WhatsApp

> **Atenção:** A desativação **não remove** as tabelas do banco de dados. Para remover completamente, execute o script `migrations/uninstall.sql` manualmente. Isso apagará **todo o histórico** de mensagens, logs e configurações.
