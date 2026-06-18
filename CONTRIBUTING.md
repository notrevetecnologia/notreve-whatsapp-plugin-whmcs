# Como Contribuir

Obrigado por querer contribuir com o **Notreve WhatsApp Plugin for WHMCS**!

Este projeto faz parte do ecossistema **Notreve WhatsApp Plugins** e contribuições são bem-vindas.

---

## Antes de Começar

- Leia o [README.md](README.md)
- Leia a [documentação de arquitetura](docs/arquitetura.md)
- Verifique se já existe uma issue aberta para o que você quer resolver ou implementar

---

## Padrão de Branches

| Tipo         | Padrão                        | Exemplo                          |
|--------------|-------------------------------|----------------------------------|
| Feature      | `feature/nome-da-funcionalidade` | `feature/envio-pdf`           |
| Bugfix       | `fix/descricao-do-bug`        | `fix/telefone-invalido`          |
| Documentação | `docs/nome-do-doc`            | `docs/instalacao`                |
| Hotfix       | `hotfix/descricao`            | `hotfix/token-exposto-no-log`    |
| Release      | `release/versao`              | `release/0.2.0`                  |

Nunca commite diretamente na branch `main` ou `desenvolvimento`.

---

## Padrão de Commits

Use mensagens de commit claras e descritivas, seguindo o padrão [Conventional Commits](https://www.conventionalcommits.org/):

```
tipo(escopo): descrição curta

Corpo opcional explicando o motivo da mudança.

Referências: #numero-da-issue
```

### Tipos

| Tipo       | Uso                                     |
|------------|-----------------------------------------|
| `feat`     | Nova funcionalidade                     |
| `fix`      | Correção de bug                         |
| `docs`     | Apenas documentação                     |
| `refactor` | Refatoração sem mudança de comportamento|
| `test`     | Adição ou correção de testes            |
| `chore`    | Tarefas de manutenção, CI, configs      |
| `style`    | Formatação, espaçamento (sem lógica)    |

### Exemplos

```
feat(queue): add retry logic for failed messages
fix(phone): normalize phone with country code
docs(readme): add cron configuration section
chore: update CHANGELOG for 0.1.0
```

---

## Como Abrir uma Issue

1. Verifique se a issue já existe antes de abrir uma nova
2. Use o título em inglês ou português, mas seja claro
3. Descreva o problema ou sugestão com o máximo de detalhes
4. Se for um bug, inclua:
   - Versão do WHMCS
   - Versão do PHP
   - Versão do plugin
   - Passos para reproduzir
   - Comportamento esperado vs. comportamento atual
   - Logs relevantes (sem tokens ou dados sensíveis)

---

## Como Abrir um Pull Request

1. Faça um fork do repositório
2. Crie uma branch no padrão correto
3. Faça suas alterações seguindo o padrão de código do projeto
4. Certifique-se de que não há credenciais ou tokens no código
5. Abra o PR com:
   - Título claro
   - Descrição do que foi feito e por quê
   - Referência à issue relacionada
   - Print ou exemplo de uso, se aplicável

---

## Como Sugerir Novos Eventos

Para sugerir suporte a novos eventos do WHMCS:

1. Abra uma issue com o título: `[Evento] NomeDoEvento`
2. Informe:
   - Nome do hook no WHMCS
   - Variáveis disponíveis no hook
   - Caso de uso prático
   - Exemplo de mensagem ideal

---

## Como Sugerir Suporte a Outros Sistemas Notreve WhatsApp Plugins

Este projeto faz parte do ecossistema **Notreve WhatsApp Plugins**.

Futuros plugins planejados:
- `notreve-whatsapp-plugin-blesta`
- `notreve-whatsapp-plugin-wordpress`
- `notreve-whatsapp-plugin-woocommerce`
- `notreve-whatsapp-plugin-clientexec`
- `notreve-whatsapp-plugin-hostbill`
- `notreve-whatsapp-plugin-mkauth`
- `notreve-whatsapp-plugin-n8n`

Para sugerir um novo plugin para outro sistema, abra uma issue com o título: `[Plugin] NomeDoSistema`

---

## Padrão de Código

- PHP seguindo PSR-2 para indentação e formatação
- Sem credenciais no código
- Sem URLs fixas de API no código
- Sem cURL espalhado fora do `ApiClient.php`
- Comentários em inglês
- Interface administrativa em português do Brasil
- Todo acesso ao banco via WHMCS Capsule (ou PDO interno do WHMCS)
- Validação e sanitização em todas as entradas do usuário

---

## Dúvidas

Abra uma issue com a tag `question` ou entre em contato via [whatsapp.notreve.com.br](https://whatsapp.notreve.com.br).
