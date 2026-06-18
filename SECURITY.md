# Security Policy

## Reportar Vulnerabilidades

Se você encontrar uma vulnerabilidade de segurança neste projeto, **não abra uma issue pública**.

Entre em contato diretamente pelo e-mail: **seguranca@notreve.com.br**

Inclua na sua mensagem:
- Descrição detalhada da vulnerabilidade
- Passos para reproduzir
- Impacto potencial
- Sugestão de correção, se houver

Responderemos em até 72 horas.

---

## Recomendações de Segurança para Usuários do Plugin

### Tokens e Credenciais

- **Nunca** publique seu token da API Notreve WhatsApp em repositórios públicos
- **Nunca** compartilhe prints do painel administrativo que contenham tokens visíveis
- Tokens são mascarados na interface, mas evite expor a tela de instâncias para usuários não autorizados
- Rotacione seu token periodicamente na plataforma Notreve WhatsApp

### Logs

- Logs internos do plugin **não gravam tokens**
- Evite exportar ou compartilhar logs sem revisar o conteúdo
- Configure limpeza periódica de logs antigos no painel
- Nunca exponha a tabela `mod_notreve_whatsapp_logs` publicamente

### Ambiente

- Mantenha o **WHMCS sempre atualizado** para a versão mais recente
- Mantenha o **PHP sempre atualizado** para uma versão com suporte ativo
- Mantenha este **plugin sempre atualizado**
- Restrinja o acesso ao painel de administração do WHMCS apenas a IPs confiáveis, se possível
- Use HTTPS em todo o ambiente WHMCS

### Arquivos

- A pasta `modules/addons/notreve_whatsapp/` deve ter permissões adequadas no servidor
- O arquivo `cron.php` não deve ser executável via HTTP — apenas via CLI
- PDFs de faturas gerados não devem ser expostos publicamente sem proteção

### Dados dos Clientes

- Números de telefone e dados de clientes são processados internamente
- Não compartilhe dumps do banco que contenham a tabela `mod_notreve_whatsapp_queue` com dados reais
- Respeite a LGPD e demais legislações de privacidade aplicáveis

### Prints e Publicações

- Cuidado ao publicar prints do painel com dados reais de clientes
- Mascare números de telefone e nomes em capturas de tela públicas

---

## Versões Suportadas

| Versão | Suporte de Segurança |
|--------|----------------------|
| 0.1.x  | Ativo                |

---

## Histórico de Segurança

Nenhum incidente registrado até o momento.
