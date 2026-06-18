<?php

namespace NotreveWhatsapp;

class TemplateParser
{
    /**
     * Replace {variable} placeholders in a template string.
     *
     * @param string $template  The raw template text
     * @param array  $data      Key-value pairs for replacement
     * @param bool   $removeUnknown  If true, removes unfilled {variables}
     */
    public static function parse(string $template, array $data, bool $removeUnknown = false): string
    {
        foreach ($data as $key => $value) {
            $template = str_replace('{' . $key . '}', (string) $value, $template);
        }

        if ($removeUnknown) {
            $template = preg_replace('/\{[a-zA-Z0-9_]+\}/', '', $template);
        }

        return $template;
    }

    /**
     * Build a data array from WHMCS hook variables for a given event.
     *
     * @param int|null $resolvedClientId Client ID already resolved by MessageService.
     *                                   When provided it takes absolute priority over hook
     *                                   vars, guaranteeing {firstname} etc. are always filled
     *                                   regardless of which fields each hook passes.
     */
    public static function buildData(string $eventName, array $vars, array $extra = [], ?int $resolvedClientId = null): array
    {
        $now = date('d/m/Y');
        $nowTime = date('H:i');

        $base = [
            'date'    => $now,
            'time'    => $nowTime,
            'empresa' => self::getSenderCompanyName(),
        ];

        // Use the pre-resolved client ID when available — it is always correct because
        // MessageService::resolveClientId() already handled every hook-specific quirk
        // (e.g. ticket_reply passes the admin's userid, not the client's).
        $clientId = $resolvedClientId;

        // Fallback for callers that don't supply a pre-resolved ID
        if (!$clientId) {
            $clientId = !empty($vars['userid'])    ? (int)$vars['userid']
                      : (!empty($vars['clientid']) ? (int)$vars['clientid']
                      : (!empty($vars['client_id']) ? (int)$vars['client_id'] : null));

            if (!$clientId && !empty($vars['ticketid'])) {
                try {
                    $t = \Illuminate\Database\Capsule\Manager::table('tbltickets')
                        ->where('id', (int)$vars['ticketid'])->first();
                    if ($t && !empty($t->userid)) $clientId = (int)$t->userid;
                } catch (\Exception $e) {}
            }
            if (!$clientId && !empty($vars['invoiceid'])) {
                try {
                    $inv = \Illuminate\Database\Capsule\Manager::table('tblinvoices')
                        ->where('id', (int)$vars['invoiceid'])->first();
                    if ($inv && !empty($inv->userid)) $clientId = (int)$inv->userid;
                } catch (\Exception $e) {}
            }
            if (!$clientId && !empty($vars['serviceid'])) {
                try {
                    $svc = \Illuminate\Database\Capsule\Manager::table('tblhosting')
                        ->where('id', (int)$vars['serviceid'])->first();
                    if ($svc && !empty($svc->userid)) $clientId = (int)$svc->userid;
                } catch (\Exception $e) {}
            }
            if (!$clientId && !empty($vars['orderid'])) {
                try {
                    $ord = \Illuminate\Database\Capsule\Manager::table('tblorders')
                        ->where('id', (int)$vars['orderid'])->first();
                    if ($ord && !empty($ord->userid)) $clientId = (int)$ord->userid;
                } catch (\Exception $e) {}
            }
        }

        if ($clientId) {
            $base = array_merge($base, self::getClientData($clientId));
        }

        // Invoice fields — prefer hook vars, fall back to DB for hooks that only pass invoiceid
        if (!empty($vars['invoiceid'])) {
            $base['invoice_id']  = $vars['invoiceid'];
            $base['invoice_url'] = self::getInvoiceUrl((int) $vars['invoiceid']);

            if (!empty($vars['amount']) || !empty($vars['duedate'])) {
                $base['invoice_total']    = number_format((float)($vars['amount'] ?? 0), 2, ',', '.');
                $base['invoice_due_date'] = $vars['duedate'] ?? '';
                $base['invoice_status']   = $vars['status'] ?? '';
            } else {
                // Fetch from DB (InvoiceOverdue / InvoiceCancelled don't carry these)
                try {
                    $inv = \Illuminate\Database\Capsule\Manager::table('tblinvoices')
                        ->where('id', (int)$vars['invoiceid'])
                        ->first();
                    if ($inv) {
                        $base['invoice_total']    = number_format((float)($inv->total ?? 0), 2, ',', '.');
                        $base['invoice_due_date'] = $inv->duedate ?? '';
                        $base['invoice_status']   = $inv->status ?? '';
                    }
                } catch (\Exception $e) {}
            }
        }

        // Ticket fields — fetch from DB for reliable status
        if (!empty($vars['ticketid'])) {
            $ticketData = self::getTicketData((int) $vars['ticketid']);
            $base = array_merge($base, $ticketData);
            // Overwrite with hook-provided vars if present
            if (!empty($vars['subject'])) $base['ticket_subject'] = $vars['subject'];
            if (!empty($vars['status']))  $base['ticket_status']  = $vars['status'];
        }

        // Service fields — fetch from DB for product name
        if (!empty($vars['serviceid'])) {
            $serviceData = self::getServiceData((int) $vars['serviceid']);
            $base = array_merge($base, $serviceData);
        }

        // Order fields
        if (!empty($vars['orderid'])) {
            $base['order_id'] = $vars['orderid'];
        }

        // Credit amount (AddCredit hook)
        if (isset($vars['credit'])) {
            $base['credit'] = number_format((float)$vars['credit'], 2, ',', '.');
        }

        // Quote fields
        if (!empty($vars['quoteid'])) {
            $quoteData = self::getQuoteData((int) $vars['quoteid']);
            $base = array_merge($base, $quoteData);
            if (!empty($vars['stage']))    $base['quote_status'] = $vars['stage'];
            if (!empty($vars['newstage'])) $base['quote_status'] = $vars['newstage'];
        }

        return array_merge($base, $extra);
    }

    private static function getSenderCompanyName(): string
    {
        try {
            $val = \Illuminate\Database\Capsule\Manager::table('tblconfiguration')
                ->where('setting', 'CompanyName')->value('value');
            return $val ? (string)$val : '';
        } catch (\Exception $e) {
            return '';
        }
    }

    private static function getClientData(int $clientId): array
    {
        try {
            $client = \Illuminate\Database\Capsule\Manager::table('tblclients')
                ->where('id', $clientId)
                ->first();

            if (!$client) {
                return [];
            }

            return [
                'client_id'   => $client->id,
                'firstname'   => $client->firstname,
                'lastname'    => $client->lastname,
                'companyname' => $client->companyname,
                'email'       => $client->email,
                'phone'       => $client->phonenumber,
            ];
        } catch (\Exception $e) {
            return [];
        }
    }

    public static function getInvoiceUrl(int $invoiceId): string
    {
        // Prefer SystemURL from WHMCS configuration table — always returns a full absolute URL
        try {
            $systemUrl = \Illuminate\Database\Capsule\Manager::table('tblconfiguration')
                ->where('setting', 'SystemURL')
                ->value('value');
            if ($systemUrl) {
                return rtrim((string) $systemUrl, '/') . '/viewinvoice.php?id=' . $invoiceId;
            }
        } catch (\Exception $e) {}

        // Fallback for environments where the DB lookup is unavailable
        if (function_exists('generateClientLink')) {
            $link = (string) generateClientLink('viewinvoice.php?id=' . $invoiceId);
            if ($link) {
                return $link;
            }
        }

        return '';
    }

    /**
     * Return the list of all supported variable names.
     */
    public static function getVariableList(): array
    {
        return [
            'client_id', 'firstname', 'lastname', 'companyname', 'email', 'phone',
            'invoice_id', 'invoice_total', 'invoice_due_date', 'invoice_status', 'invoice_url',
            'ticket_id', 'ticket_subject', 'ticket_status',
            'service_id', 'service_product', 'service_domain', 'service_status',
            'order_id',
            'credit',
            'quote_id', 'quote_subject', 'quote_total', 'quote_expiry', 'quote_status',
            'domain_name', 'domain_expiry_date', 'domain_id', 'days_to_expiry',
            'days_late', 'days_pending', 'suspended_days', 'months_active',
            'autologin_url', 'autologin_expiry',
            'verification_code', 'verification_url', 'verification_expiry',
            'empresa',
            'date', 'time',
        ];
    }

    /**
     * Returns variables with descriptions for display in the UI.
     */
    public static function getVariableDescriptions(): array
    {
        return [
            '{firstname}'        => ['desc' => 'Primeiro nome do cliente',          'ex' => 'João'],
            '{lastname}'         => ['desc' => 'Sobrenome do cliente',               'ex' => 'Silva'],
            '{companyname}'      => ['desc' => 'Empresa do cliente',                 'ex' => 'Empresa do Cliente Ltda'],
            '{empresa}'          => ['desc' => 'Nome da sua empresa (remetente)',     'ex' => 'Notreve Tecnologia'],
            '{email}'            => ['desc' => 'E-mail do cliente',                  'ex' => 'joao@exemplo.com'],
            '{phone}'            => ['desc' => 'Telefone do cliente',                'ex' => '5527999999999'],
            '{invoice_id}'       => ['desc' => 'Número da fatura',                   'ex' => '5432'],
            '{invoice_total}'    => ['desc' => 'Valor total da fatura',              'ex' => '150,00'],
            '{invoice_due_date}' => ['desc' => 'Data de vencimento da fatura',       'ex' => '15/07/2025'],
            '{invoice_status}'   => ['desc' => 'Status da fatura',                   'ex' => 'Unpaid'],
            '{invoice_url}'      => ['desc' => 'Link da fatura para pagamento',      'ex' => 'https://seusite.com/viewinvoice.php?id=5432'],
            '{ticket_id}'        => ['desc' => 'Número do ticket',                   'ex' => '987'],
            '{ticket_subject}'   => ['desc' => 'Assunto do ticket',                  'ex' => 'Problema de acesso'],
            '{ticket_status}'    => ['desc' => 'Status do ticket',                   'ex' => 'Em Andamento'],
            '{service_id}'       => ['desc' => 'ID do serviço',                      'ex' => '342'],
            '{service_product}'  => ['desc' => 'Nome do produto/plano',              'ex' => 'Hospedagem Business'],
            '{service_domain}'   => ['desc' => 'Domínio do serviço',                 'ex' => 'meusite.com.br'],
            '{service_status}'   => ['desc' => 'Status do serviço',                  'ex' => 'Active'],
            '{order_id}'         => ['desc' => 'Número do pedido',                   'ex' => '201'],
            '{credit}'           => ['desc' => 'Valor do crédito adicionado',        'ex' => '50,00'],
            '{quote_id}'         => ['desc' => 'Número da cotação',                  'ex' => '12'],
            '{quote_subject}'    => ['desc' => 'Assunto da cotação',                 'ex' => 'Proposta de serviços'],
            '{quote_total}'      => ['desc' => 'Valor total da cotação',             'ex' => '1.200,00'],
            '{quote_expiry}'     => ['desc' => 'Data de validade da cotação',        'ex' => '30/07/2025'],
            '{quote_status}'     => ['desc' => 'Status da cotação',                  'ex' => 'Delivered'],
            '{domain_name}'      => ['desc' => 'Nome do domínio',                    'ex' => 'meusite.com.br'],
            '{domain_expiry_date}' => ['desc' => 'Data de expiração do domínio',    'ex' => '2025-12-01'],
            '{domain_id}'        => ['desc' => 'ID do domínio no sistema',           'ex' => '45'],
            '{days_to_expiry}'   => ['desc' => 'Dias restantes para expirar',        'ex' => '5'],
            '{days_late}'        => ['desc' => 'Dias de atraso na fatura',           'ex' => '6'],
            '{days_pending}'     => ['desc' => 'Dias que o pedido está pendente',    'ex' => '3'],
            '{suspended_days}'   => ['desc' => 'Dias que o serviço está suspenso',   'ex' => '45'],
            '{months_active}'         => ['desc' => 'Meses desde a ativação do serviço',       'ex' => '3'],
            '{autologin_url}'         => ['desc' => 'Link de acesso seguro (SecureAutoLogin)',  'ex' => 'https://seusite.com/clientarea.php?notreve_token=...'],
            '{autologin_expiry}'      => ['desc' => 'Validade do link de acesso (em horas)',    'ex' => '72'],
            '{verification_code}'     => ['desc' => 'Código de verificação de 6 dígitos',       'ex' => '847291'],
            '{verification_url}'      => ['desc' => 'Link para verificação automática do número','ex' => 'https://seusite.com/clientarea.php?notreve_verify=...'],
            '{verification_expiry}'   => ['desc' => 'Validade do código de verificação (min)',   'ex' => '15'],
            '{date}'             => ['desc' => 'Data atual',                         'ex' => date('d/m/Y')],
            '{time}'             => ['desc' => 'Hora atual',                         'ex' => date('H:i')],
        ];
    }

    /**
     * Render a quick preview with dummy data.
     */
    public static function preview(string $template): string
    {
        $dummy = [
            'client_id'          => '1001',
            'empresa'            => 'Notreve Tecnologia',
            'firstname'          => 'João',
            'lastname'           => 'Silva',
            'companyname'        => 'Empresa Exemplo',
            'email'              => 'joao@exemplo.com.br',
            'phone'              => '5527999999999',
            'invoice_id'         => '5432',
            'invoice_total'      => '150,00',
            'invoice_due_date'   => '15/07/2025',
            'invoice_status'     => 'Unpaid',
            'invoice_url'        => 'https://seusite.com.br/viewinvoice.php?id=5432',
            'ticket_id'          => '987',
            'ticket_subject'     => 'Problema de acesso ao painel',
            'ticket_status'      => 'Em Andamento',
            'service_id'         => '342',
            'service_product'    => 'Hospedagem Business',
            'service_domain'     => 'meusite.com.br',
            'service_status'     => 'Active',
            'order_id'           => '201',
            'credit'             => '50,00',
            'quote_id'           => '12',
            'quote_subject'      => 'Proposta de serviços',
            'quote_total'        => '1.200,00',
            'quote_expiry'       => '30/07/2025',
            'quote_status'       => 'Delivered',
            'domain_name'        => 'meusite.com.br',
            'domain_expiry_date' => '2025-12-01',
            'domain_id'          => '45',
            'days_to_expiry'     => '5',
            'days_late'          => '6',
            'days_pending'       => '3',
            'suspended_days'     => '45',
            'months_active'        => '3',
            'autologin_url'        => 'https://seusite.com.br/clientarea.php?notreve_token=abc123',
            'autologin_expiry'     => '72',
            'verification_code'    => '847291',
            'verification_url'     => 'https://seusite.com.br/clientarea.php?notreve_verify=xyz',
            'verification_expiry'  => '15',
            'date'               => date('d/m/Y'),
            'time'               => date('H:i'),
        ];

        return self::parse($template, $dummy, false);
    }

    private static function getTicketData(int $ticketId): array
    {
        try {
            $ticket = \Illuminate\Database\Capsule\Manager::table('tbltickets')
                ->where('id', $ticketId)
                ->first();

            if (!$ticket) return [];

            return [
                'ticket_id'      => $ticket->id,
                'ticket_subject' => $ticket->title ?? '',
                'ticket_status'  => $ticket->status ?? '',
            ];
        } catch (\Exception $e) {
            return [];
        }
    }

    private static function getServiceData(int $serviceId): array
    {
        try {
            $service = \Illuminate\Database\Capsule\Manager::table('tblhosting')
                ->where('id', $serviceId)
                ->first();

            if (!$service) return [];

            $product = \Illuminate\Database\Capsule\Manager::table('tblproducts')
                ->where('id', $service->packageid)
                ->first();

            return [
                'service_id'      => $service->id,
                'service_product' => $product->name ?? '',
                'service_domain'  => $service->domain ?? '',
                'service_status'  => $service->domainstatus ?? '',
            ];
        } catch (\Exception $e) {
            return [];
        }
    }

    private static function getQuoteData(int $quoteId): array
    {
        try {
            $quote = \Illuminate\Database\Capsule\Manager::table('tblquotes')
                ->where('id', $quoteId)
                ->first();

            if (!$quote) return [];

            return [
                'quote_id'      => $quote->id,
                'quote_subject' => $quote->subject ?? '',
                'quote_total'   => number_format((float) ($quote->total ?? 0), 2, ',', '.'),
                'quote_expiry'  => $quote->expirationdate ?? '',
                'quote_status'  => $quote->stage ?? '',
            ];
        } catch (\Exception $e) {
            return [];
        }
    }
}
