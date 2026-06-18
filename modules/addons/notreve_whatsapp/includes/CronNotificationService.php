<?php

namespace NotreveWhatsapp;

use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * Executes time-based notification scans once per day via DailyCronJob hook.
 * Each method queries the WHMCS database for records matching an exact date
 * condition, so notifications fire only on the right day without duplicates.
 */
class CronNotificationService
{
    public static function run(): void
    {
        if (!SettingsService::isEnabled()) {
            return;
        }

        try { self::checkInvoicesLate(6); }  catch (\Throwable $e) { LogService::debug('CronNotif invoice_6: ' . $e->getMessage()); }
        try { self::checkInvoicesLate(15); } catch (\Throwable $e) { LogService::debug('CronNotif invoice_15: ' . $e->getMessage()); }
        try { self::checkInvoicesLate(30); } catch (\Throwable $e) { LogService::debug('CronNotif invoice_30: ' . $e->getMessage()); }
        try { self::checkDomainExpiring(5); } catch (\Throwable $e) { LogService::debug('CronNotif domain_5: ' . $e->getMessage()); }
        try { self::checkOrdersPending(3); }  catch (\Throwable $e) { LogService::debug('CronNotif order_3: ' . $e->getMessage()); }
        try { self::checkServicesSuspended(45); } catch (\Throwable $e) { LogService::debug('CronNotif suspended_45: ' . $e->getMessage()); }
        try { self::checkServicesActiveMonths(3); } catch (\Throwable $e) { LogService::debug('CronNotif svc_3mo: ' . $e->getMessage()); }
        try { self::checkBirthdays(); } catch (\Throwable $e) { LogService::debug('CronNotif birthday: ' . $e->getMessage()); }
    }

    // -------------------------------------------------------
    // Invoice: X days overdue
    // -------------------------------------------------------

    private static function checkInvoicesLate(int $days): void
    {
        $eventName = 'invoice_' . $days . '_days_late';
        $template  = self::getTemplate($eventName);
        if (!$template) {
            return;
        }

        $targetDate = date('Y-m-d', strtotime("-{$days} days"));

        $invoices = Capsule::table('tblinvoices')
            ->where('duedate', $targetDate)
            ->where('status', 'Unpaid')
            ->get();

        foreach ($invoices as $invoice) {
            $clientId = (int) ($invoice->userid ?? 0);
            if (!$clientId) {
                continue;
            }
            if (self::alreadySentToday($eventName, $clientId, 'invoice_id', (int) $invoice->id)) {
                continue;
            }

            $phone = self::resolvePhone($clientId);
            if (!$phone) {
                continue;
            }

            $vars  = ['invoiceid' => $invoice->id, 'userid' => $invoice->userid];
            $extra = ['days_late' => $days];
            $data  = TemplateParser::buildData($eventName, $vars, $extra, $clientId);
            $data['days_late'] = $days;
            $message = TemplateParser::parse($template->message, $data, true);

            self::enqueue($template, [
                'event_name'  => $eventName,
                'client_id'   => $clientId,
                'client_name' => self::resolveClientName($clientId),
                'invoice_id'  => (int) $invoice->id,
                'phone'       => $phone,
                'message'     => $message,
                'payload'     => json_encode($vars),
            ]);
        }
    }

    // -------------------------------------------------------
    // Domain: expiring in X days
    // -------------------------------------------------------

    private static function checkDomainExpiring(int $days): void
    {
        $eventName = 'domain_expiring_' . $days . '_days';
        $template  = self::getTemplate($eventName);
        if (!$template) {
            return;
        }

        $targetDate = date('Y-m-d', strtotime("+{$days} days"));

        $domains = Capsule::table('tbldomains')
            ->where('expirydate', $targetDate)
            ->where('status', 'Active')
            ->get();

        foreach ($domains as $domain) {
            $clientId = (int) ($domain->userid ?? 0);
            if (!$clientId) {
                continue;
            }
            if (self::alreadySentToday($eventName, $clientId, null, null)) {
                continue;
            }

            $phone = self::resolvePhone($clientId);
            if (!$phone) {
                continue;
            }

            $vars  = ['userid' => $domain->userid];
            $extra = [
                'domain_name'        => $domain->domain ?? '',
                'domain_expiry_date' => $domain->expirydate ?? '',
                'domain_id'          => $domain->id,
                'days_to_expiry'     => $days,
            ];
            $data    = TemplateParser::buildData($eventName, $vars, $extra, $clientId);
            $message = TemplateParser::parse($template->message, $data, true);

            self::enqueue($template, [
                'event_name'  => $eventName,
                'client_id'   => $clientId,
                'client_name' => self::resolveClientName($clientId),
                'phone'       => $phone,
                'message'     => $message,
                'payload'     => json_encode(array_merge($vars, $extra)),
            ]);
        }
    }

    // -------------------------------------------------------
    // Order: pending for X days
    // -------------------------------------------------------

    private static function checkOrdersPending(int $days): void
    {
        $eventName = 'order_pending_' . $days . '_days';
        $template  = self::getTemplate($eventName);
        if (!$template) {
            return;
        }

        $targetDate = date('Y-m-d', strtotime("-{$days} days"));

        $orders = Capsule::table('tblorders')
            ->whereDate('date', $targetDate)
            ->where('status', 'Pending')
            ->get();

        foreach ($orders as $order) {
            $clientId = (int) ($order->userid ?? 0);
            if (!$clientId) {
                continue;
            }
            if (self::alreadySentToday($eventName, $clientId, 'order_id', (int) $order->id)) {
                continue;
            }

            $phone = self::resolvePhone($clientId);
            if (!$phone) {
                continue;
            }

            $vars  = ['userid' => $order->userid, 'orderid' => $order->id];
            $extra = ['days_pending' => $days];
            $data  = TemplateParser::buildData($eventName, $vars, $extra, $clientId);
            $data['days_pending'] = $days;
            $message = TemplateParser::parse($template->message, $data, true);

            self::enqueue($template, [
                'event_name'  => $eventName,
                'client_id'   => $clientId,
                'client_name' => self::resolveClientName($clientId),
                'order_id'    => (int) $order->id,
                'phone'       => $phone,
                'message'     => $message,
                'payload'     => json_encode($vars),
            ]);
        }
    }

    // -------------------------------------------------------
    // Service: suspended for X days
    // -------------------------------------------------------

    private static function checkServicesSuspended(int $days): void
    {
        $eventName = 'service_suspended_' . $days . '_days';
        $template  = self::getTemplate($eventName);
        if (!$template) {
            return;
        }

        $targetDate = date('Y-m-d', strtotime("-{$days} days"));

        $services = Capsule::table('tblhosting')
            ->whereDate('suspensiondate', $targetDate)
            ->where('domainstatus', 'Suspended')
            ->get();

        foreach ($services as $service) {
            $clientId = (int) ($service->userid ?? 0);
            if (!$clientId) {
                continue;
            }
            if (self::alreadySentToday($eventName, $clientId, 'service_id', (int) $service->id)) {
                continue;
            }

            $phone = self::resolvePhone($clientId);
            if (!$phone) {
                continue;
            }

            $vars  = ['userid' => $service->userid, 'serviceid' => $service->id];
            $extra = ['suspended_days' => $days];
            $data  = TemplateParser::buildData($eventName, $vars, $extra, $clientId);
            $data['suspended_days'] = $days;
            $message = TemplateParser::parse($template->message, $data, true);

            self::enqueue($template, [
                'event_name'  => $eventName,
                'client_id'   => $clientId,
                'client_name' => self::resolveClientName($clientId),
                'service_id'  => (int) $service->id,
                'phone'       => $phone,
                'message'     => $message,
                'payload'     => json_encode($vars),
            ]);
        }
    }

    // -------------------------------------------------------
    // Service: active for X months (retention follow-up)
    // -------------------------------------------------------

    private static function checkServicesActiveMonths(int $months): void
    {
        $eventName = 'service_check_' . $months . '_months';
        $template  = self::getTemplate($eventName);
        if (!$template) {
            return;
        }

        $targetDate = date('Y-m-d', strtotime('-' . ($months * 30) . ' days'));

        $services = Capsule::table('tblhosting')
            ->whereDate('regdate', $targetDate)
            ->where('domainstatus', 'Active')
            ->get();

        foreach ($services as $service) {
            $clientId = (int) ($service->userid ?? 0);
            if (!$clientId) {
                continue;
            }
            if (self::alreadySentToday($eventName, $clientId, 'service_id', (int) $service->id)) {
                continue;
            }

            $phone = self::resolvePhone($clientId);
            if (!$phone) {
                continue;
            }

            $vars  = ['userid' => $service->userid, 'serviceid' => $service->id];
            $extra = ['months_active' => $months];
            $data  = TemplateParser::buildData($eventName, $vars, $extra, $clientId);
            $data['months_active'] = $months;
            $message = TemplateParser::parse($template->message, $data, true);

            self::enqueue($template, [
                'event_name'  => $eventName,
                'client_id'   => $clientId,
                'client_name' => self::resolveClientName($clientId),
                'service_id'  => (int) $service->id,
                'phone'       => $phone,
                'message'     => $message,
                'payload'     => json_encode($vars),
            ]);
        }
    }

    // -------------------------------------------------------
    // Birthday (requires birthday_custom_field_id setting)
    // -------------------------------------------------------

    private static function checkBirthdays(): void
    {
        $eventName = 'birthday_client';
        $template  = self::getTemplate($eventName);
        if (!$template) {
            return;
        }

        $fieldId = (int) SettingsService::get('birthday_custom_field_id', '0');
        if (!$fieldId) {
            return;
        }

        $todayMD = date('m-d');

        $values = Capsule::table('tblcustomfieldsvalues')
            ->where('fieldid', $fieldId)
            ->whereNotNull('value')
            ->where('value', '!=', '')
            ->get();

        foreach ($values as $fieldValue) {
            $parsed = self::parseBirthdayMD((string) ($fieldValue->value ?? ''));
            if ($parsed !== $todayMD) {
                continue;
            }

            $clientId = (int) ($fieldValue->relid ?? 0);
            if (!$clientId) {
                continue;
            }
            if (self::alreadySentToday($eventName, $clientId, null, null)) {
                continue;
            }

            $phone = self::resolvePhone($clientId);
            if (!$phone) {
                continue;
            }

            $vars    = ['userid' => $clientId];
            $data    = TemplateParser::buildData($eventName, $vars, [], $clientId);
            $message = TemplateParser::parse($template->message, $data, true);

            self::enqueue($template, [
                'event_name'  => $eventName,
                'client_id'   => $clientId,
                'client_name' => self::resolveClientName($clientId),
                'phone'       => $phone,
                'message'     => $message,
                'payload'     => json_encode($vars),
            ]);
        }
    }

    // -------------------------------------------------------
    // Helpers
    // -------------------------------------------------------

    private static function parseBirthdayMD(string $value): string
    {
        // YYYY-MM-DD
        if (preg_match('/^\d{4}-(\d{2})-(\d{2})$/', $value, $m)) {
            return $m[1] . '-' . $m[2];
        }
        // DD/MM/YYYY or DD/MM
        if (preg_match('/^(\d{2})\/(\d{2})/', $value, $m)) {
            return $m[2] . '-' . $m[1];
        }
        // MM-DD
        if (preg_match('/^(\d{2})-(\d{2})$/', $value, $m)) {
            return $m[1] . '-' . $m[2];
        }
        return '';
    }

    private static function getTemplate(string $eventName): ?object
    {
        return Capsule::table('mod_notreve_whatsapp_templates')
            ->where('event_name', $eventName)
            ->where('enabled', 1)
            ->first() ?: null;
    }

    /**
     * Prevents duplicate sends on the same day for the same event+client+(entity).
     */
    private static function alreadySentToday(string $eventName, int $clientId, ?string $entityCol, ?int $entityId): bool
    {
        $today = date('Y-m-d');

        $q = Capsule::table('mod_notreve_whatsapp_queue')
            ->where('event_name', $eventName)
            ->where('client_id', $clientId)
            ->whereDate('created_at', $today)
            ->whereIn('status', ['pending', 'processing', 'sent', 'waiting_retry']);

        if ($entityCol && $entityId) {
            $q->where($entityCol, $entityId);
        }

        if ($q->exists()) {
            return true;
        }

        $l = Capsule::table('mod_notreve_whatsapp_logs')
            ->where('event_name', $eventName)
            ->where('client_id', $clientId)
            ->whereDate('created_at', $today);

        return $l->exists();
    }

    private static function enqueue(object $template, array $data): void
    {
        $data['message_type'] = 'text';

        if (!empty($template->preferred_instance_id)) {
            $data['instance_id'] = (int) $template->preferred_instance_id;
        }

        if (!isset($data['status'])) {
            $data['status'] = 'pending';
        }

        QueueService::add($data);
    }

    private static function resolvePhone(int $clientId): ?string
    {
        try {
            $pref = Capsule::table('mod_notreve_whatsapp_client_preferences')
                ->where('client_id', $clientId)
                ->first();

            if ($pref && !(bool) $pref->whatsapp_enabled) {
                return null;
            }

            $rawPhone = null;
            if ($pref && !empty($pref->phone_override)) {
                $rawPhone = $pref->phone_override;
            } else {
                $client   = Capsule::table('tblclients')->where('id', $clientId)->first();
                $rawPhone = $client->phonenumber ?? null;
            }

            if (empty($rawPhone)) {
                return null;
            }

            $countryCode = SettingsService::get('default_country_code', '55');
            return PhoneHelper::normalize($rawPhone, $countryCode) ?: null;
        } catch (\Exception $e) {
            return null;
        }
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
