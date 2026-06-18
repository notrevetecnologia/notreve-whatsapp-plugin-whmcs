# Notreve WhatsApp para WHMCS

O **Notreve WhatsApp para WHMCS** é um módulo que integra o envio automático de mensagens via WhatsApp diretamente ao WHMCS, mantendo seus clientes informados em cada etapa — de faturas a tickets, serviços, domínios e muito mais.

Com ele, você configura templates personalizados para cada evento, gerencia múltiplas conexões WhatsApp, controla uma fila de envios com retry automático e acompanha tudo em tempo real pelo painel administrativo.

---

## ⚙️ Funcionalidades

**Notificações automáticas por evento**
- Fatura criada, paga, vencida, cancelada e lembrete de vencimento
- Fatura em atraso: avisos progressivos em 6, 15 e 30 dias
- Crédito adicionado à conta
- Ticket aberto, respondido pelo suporte, respondido pelo cliente e finalizado
- Pedido criado e aprovado
- Pedido pendente há 3 dias
- Serviço ativado, suspenso, reativado e cancelado
- Serviço suspenso há 45 dias
- Domínio expirando em 5 dias
- Cotação criada e atualizada
- Cliente criado, login detectado, senha alterada
- Aniversário do cliente (via campo personalizado)
- Follow-up de fidelização: serviços ativos há 3 meses

**Painel de gerenciamento**
- Múltiplas instâncias WhatsApp com prioridade, balanceamento por peso e limites de envio
- Templates personalizáveis por evento com variáveis dinâmicas e emojis
- Fila de envio com processamento pelo cron, retry automático e ações manuais
- Logs completos com código HTTP e resposta da API
- Comunicação em massa com filtros por produto, status de fatura e lista manual
- Teste de envio diretamente pelo painel

**Recursos de segurança**
- **SecureAutoLogin:** envia link temporário de acesso via WhatsApp — o cliente entra na conta sem senha (token de uso único, válido por 72h)
- **Verificação de número:** confirma via código de 6 dígitos ou link que o WhatsApp pertence ao cliente, com proteção contra força bruta
- Widget no perfil do cliente no admin com botões de ação rápida

---

## 🧩 Requisitos

- WHMCS 7.x ou superior (recomendado 8.x)
- PHP 7.4 ou superior
- Extensão PHP: cURL
- Cron do WHMCS ativo
- Conta na **Notreve WhatsApp API** — veja abaixo

---

## 📡 API Notreve WhatsApp

Este módulo é **gratuito e de código aberto**. Para utilizá-lo, é necessário contratar a **Notreve WhatsApp API** junto à Notreve Tecnologia LTDA.

A API é o serviço responsável pelo envio efetivo das mensagens WhatsApp. Sem ela, o módulo não envia mensagens.

Contrate e saiba mais: **[notreve.com.br](https://notreve.com.br)**

---

## 📦 Instalação

1. Copie a pasta `notreve_whatsapp` para `modules/addons/` do seu WHMCS
2. Acesse **Configurações → Módulos de Addon → Notreve WhatsApp → Ativar**
3. Cadastre sua instância em **Notreve WhatsApp → Instâncias**
4. Configure os templates em **Notreve WhatsApp → Templates**
5. Verifique se o cron do WHMCS está ativo

---

## 📄 Guia completo de configuração

Instruções detalhadas de instalação, configuração de instâncias, templates, eventos, fila, recursos de segurança e solução de problemas:

[WHMCS-SETUP.md](WHMCS-SETUP.md)

---

## 📄 Histórico de versões

Confira todas as mudanças no arquivo [CHANGELOG.md](CHANGELOG.md)

---

## 📄 Licença

Este módulo é gratuito e de código aberto. A redistribuição é permitida desde que mantida a atribuição de autoria.

A utilização requer a contratação da **Notreve WhatsApp API** junto à Notreve Tecnologia LTDA.

© 2025 [Notreve Tecnologia LTDA](https://notreve.com.br) — Todos os direitos reservados.
