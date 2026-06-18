<?php

namespace NotreveWhatsapp;

use Illuminate\Database\Capsule\Manager as Capsule;

class LogService
{
    public static function log(array $data): int
    {
        $defaults = [
            'queue_id'            => null,
            'event_name'          => null,
            'client_id'           => null,
            'client_name'         => null,
            'instance_id'         => null,
            'phone'               => null,
            'message_type'        => 'text',
            'message'             => null,
            'attachment_name'     => null,
            'whatsapp_message_id' => null,
            'status'              => 'sent',
            'http_code'           => null,
            'response_body'       => null,
            'error_message'       => null,
            'created_at'          => date('Y-m-d H:i:s'),
            'sent_at'             => null,
        ];

        $row = array_merge($defaults, $data);

        // Never store token in logs
        if (!empty($row['response_body'])) {
            $row['response_body'] = substr($row['response_body'], 0, 65000);
        }

        try {
            return Capsule::table('mod_notreve_whatsapp_logs')->insertGetId($row);
        } catch (\Exception $e) {
            // Columns added in a newer version may not exist yet on this installation.
            // Fall back to inserting without them so existing functionality never breaks.
            if (stripos($e->getMessage(), 'client_name') !== false
                || stripos($e->getMessage(), 'whatsapp_message_id') !== false) {
                unset($row['client_name'], $row['whatsapp_message_id']);
                return Capsule::table('mod_notreve_whatsapp_logs')->insertGetId($row);
            }
            throw $e;
        }
    }

    public static function logAttempt(array $data): void
    {
        $defaults = [
            'queue_id'       => null,
            'instance_id'    => null,
            'attempt_number' => 1,
            'status'         => 'failed',
            'http_code'      => null,
            'response_body'  => null,
            'error_message'  => null,
            'created_at'     => date('Y-m-d H:i:s'),
        ];

        Capsule::table('mod_notreve_whatsapp_attempts')->insert(
            array_merge($defaults, $data)
        );
    }

    public static function getRecentLogs(int $limit = 10): array
    {
        return Capsule::table('mod_notreve_whatsapp_logs')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    public static function getRecentErrors(int $limit = 5): array
    {
        return Capsule::table('mod_notreve_whatsapp_logs')
            ->where('status', 'failed')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    public static function countByStatus(string $status): int
    {
        return Capsule::table('mod_notreve_whatsapp_logs')
            ->where('status', $status)
            ->count();
    }

    public static function getLogs(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $query = Capsule::table('mod_notreve_whatsapp_logs');

        if (!empty($filters['event_name'])) {
            $query->where('event_name', $filters['event_name']);
        }
        if (!empty($filters['client_id'])) {
            $query->where('client_id', (int) $filters['client_id']);
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['instance_id'])) {
            $query->where('instance_id', (int) $filters['instance_id']);
        }
        if (!empty($filters['date_from'])) {
            $query->where('created_at', '>=', $filters['date_from'] . ' 00:00:00');
        }
        if (!empty($filters['date_to'])) {
            $query->where('created_at', '<=', $filters['date_to'] . ' 23:59:59');
        }

        $total = $query->count();
        $rows  = $query->orderByDesc('created_at')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->toArray();

        self::hydrateClientNames($rows);

        return ['total' => $total, 'rows' => $rows];
    }

    public static function clearOldLogs(int $daysToKeep = 90): int
    {
        return Capsule::table('mod_notreve_whatsapp_logs')
            ->where('created_at', '<', date('Y-m-d H:i:s', strtotime("-{$daysToKeep} days")))
            ->delete();
    }

    /**
     * Fill client_name on rows that are missing it, using a single batch query.
     * Handles installations where the ALTER TABLE migration hasn't run yet.
     */
    private static function hydrateClientNames(array &$rows): void
    {
        $missing = [];
        foreach ($rows as $row) {
            if (empty($row->client_name) && !empty($row->client_id)) {
                $missing[(int)$row->client_id] = true;
            }
        }
        if (!$missing) return;

        try {
            $clients = Capsule::table('tblclients')
                ->whereIn('id', array_keys($missing))
                ->get(['id', 'firstname', 'lastname', 'companyname'])
                ->keyBy('id');

            foreach ($rows as $row) {
                if (empty($row->client_name) && !empty($row->client_id) && isset($clients[$row->client_id])) {
                    $c    = $clients[$row->client_id];
                    $name = trim(($c->firstname ?? '') . ' ' . ($c->lastname ?? ''));
                    if (!empty($c->companyname)) {
                        $name .= ($name ? ' / ' : '') . $c->companyname;
                    }
                    $row->client_name = $name ?: null;
                }
            }
        } catch (\Exception $e) {}
    }

    public static function debug(string $message, array $context = []): void
    {
        if (!SettingsService::isDebugMode()) {
            return;
        }
        // Log to WHMCS activity log if available
        if (function_exists('logActivity')) {
            logActivity('[NW Debug] ' . $message . (!empty($context) ? ' | ' . json_encode($context) : ''));
        }
    }
}
