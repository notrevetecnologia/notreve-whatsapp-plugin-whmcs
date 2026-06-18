<?php

namespace NotreveWhatsapp;

use Illuminate\Database\Capsule\Manager as Capsule;

class MessageService
{
    /**
     * Prepare and enqueue a message for a given WHMCS event.
     * Called by hooks — does NOT send immediately.
     */
    public static function queueEvent(string $eventName, array $vars): void
    {
        if (!SettingsService::isEnabled()) {
            return;
        }

        $template = self::getTemplate($eventName);

        if (!$template || !(bool) $template->enabled) {
            return;
        }

        $clientId = self::resolveClientId($eventName, $vars);

        if (!$clientId) {
            LogService::debug('No client_id for event ' . $eventName, $vars);
            return;
        }

        $phone = self::resolvePhone($clientId, $vars);

        if (!$phone) {
            return;
        }

        $data    = TemplateParser::buildData($eventName, $vars, [], $clientId);
        $message = TemplateParser::parse($template->message, $data, true);

        $clientName = self::resolveClientName($clientId);

        $queueData = [
            'event_name'   => $eventName,
            'client_id'    => $clientId,
            'client_name'  => $clientName,
            'invoice_id'   => $vars['invoiceid'] ?? null,
            'ticket_id'    => $vars['ticketid'] ?? null,
            'service_id'   => $vars['serviceid'] ?? null,
            'order_id'     => $vars['orderid'] ?? null,
            'phone'        => $phone,
            'message_type' => 'text',
            'message'      => $message,
            'payload'      => json_encode($vars),
            'status'       => 'pending',
        ];

        // Store quote ID when available
        if (!empty($vars['quoteid'])) {
            $queueData['quote_id'] = (int) $vars['quoteid'];
        }

        // Handle attachment
        if ((bool) $template->send_attachment && SettingsService::get('send_invoice_pdf', '0') === '1') {
            $queueData['message_type'] = 'document';
        }

        // Preferred instance from template
        if (!empty($template->preferred_instance_id)) {
            $queueData['instance_id'] = (int) $template->preferred_instance_id;
        }

        QueueService::add($queueData);
    }

    private static function getTemplate(string $eventName): ?object
    {
        return Capsule::table('mod_notreve_whatsapp_templates')
            ->where('event_name', $eventName)
            ->first() ?: null;
    }

    private static function resolveClientId(string $eventName, array $vars): ?int
    {
        $fallbackUserId = null;

        // Direct client ID fields
        foreach (['userid', 'clientid', 'client_id'] as $key) {
            if (!empty($vars[$key])) {
                // For ticket admin reply, userid is the admin ID — skip and use ticket lookup
                if ($key === 'userid' && in_array($eventName, ['ticket_reply'], true)) {
                    $fallbackUserId = (int) $vars[$key];
                    break;
                }
                return (int) $vars[$key];
            }
        }

        // For ticket events: look up client from ticket table
        if (!empty($vars['ticketid'])) {
            $ticket = Capsule::table('tbltickets')
                ->where('id', (int) $vars['ticketid'])
                ->first();
            if ($ticket && !empty($ticket->userid)) {
                return (int) $ticket->userid;
            }
        }

        // Fallback: ticket_reply without ticketid — use userid as last resort
        if ($fallbackUserId) {
            return $fallbackUserId;
        }

        // For order events: look up client from order table
        if (!empty($vars['orderid'])) {
            $order = Capsule::table('tblorders')
                ->where('id', (int) $vars['orderid'])
                ->first();
            if ($order && !empty($order->userid)) {
                return (int) $order->userid;
            }
        }

        // For service events: look up client from hosting table
        if (!empty($vars['serviceid'])) {
            $service = Capsule::table('tblhosting')
                ->where('id', (int) $vars['serviceid'])
                ->first();
            if ($service && !empty($service->userid)) {
                return (int) $service->userid;
            }
        }

        // For invoice events: look up client from invoice table
        // (InvoiceOverdue and InvoiceCancelled hooks only provide invoiceid, no userid)
        if (!empty($vars['invoiceid'])) {
            $invoice = Capsule::table('tblinvoices')
                ->where('id', (int) $vars['invoiceid'])
                ->first();
            if ($invoice && !empty($invoice->userid)) {
                return (int) $invoice->userid;
            }
        }

        // For quote events: look up client from quotes table
        if (!empty($vars['quoteid'])) {
            $quote = Capsule::table('tblquotes')
                ->where('id', (int) $vars['quoteid'])
                ->first();
            if ($quote && !empty($quote->userid)) {
                return (int) $quote->userid;
            }
        }

        return null;
    }

    private static function resolvePhone(int $clientId, array $vars): ?string
    {
        // Check for client phone override
        $pref = Capsule::table('mod_notreve_whatsapp_client_preferences')
            ->where('client_id', $clientId)
            ->first();

        if ($pref && !(bool) $pref->whatsapp_enabled) {
            LogService::debug('WhatsApp disabled for client ' . $clientId);
            return null;
        }

        $rawPhone = null;

        if ($pref && !empty($pref->phone_override)) {
            $rawPhone = $pref->phone_override;
        } else {
            $client = Capsule::table('tblclients')
                ->where('id', $clientId)
                ->first();
            $rawPhone = $client->phonenumber ?? null;
        }

        if (empty($rawPhone)) {
            LogService::debug('No phone for client ' . $clientId);
            return null;
        }

        $countryCode = SettingsService::get('default_country_code', '55');
        $normalized  = PhoneHelper::normalize($rawPhone, $countryCode);

        if (!$normalized) {
            LogService::debug('Invalid phone for client ' . $clientId . ': ' . $rawPhone);
            return null;
        }

        return $normalized;
    }

    private static function resolveClientName(int $clientId): ?string
    {
        try {
            $c = Capsule::table('tblclients')
                ->where('id', $clientId)
                ->first(['firstname', 'lastname', 'companyname']);

            if (!$c) {
                return null;
            }

            $name = trim(($c->firstname ?? '') . ' ' . ($c->lastname ?? ''));
            if (!empty($c->companyname)) {
                $name .= ($name ? ' / ' : '') . $c->companyname;
            }
            return $name ?: null;
        } catch (\Exception $e) {
            return null;
        }
    }
}
