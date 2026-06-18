<?php

namespace NotreveWhatsapp;

use Illuminate\Database\Capsule\Manager as Capsule;

class QueueService
{
    public static function add(array $data): int
    {
        $defaults = [
            'event_name'      => '',
            'client_id'       => null,
            'invoice_id'      => null,
            'ticket_id'       => null,
            'service_id'      => null,
            'order_id'        => null,
            'instance_id'     => null,
            'phone'           => null,
            'message_type'    => 'text',
            'message'         => '',
            'attachment_path' => null,
            'attachment_url'  => null,
            'attachment_name' => null,
            'payload'         => null,
            'status'          => 'pending',
            'attempts'        => 0,
            'max_attempts'    => (int) SettingsService::get('queue_max_attempts', 3),
            'priority'        => 10,
            'scheduled_at'    => date('Y-m-d H:i:s'),
            'processed_at'    => null,
            'last_error'      => null,
            'created_at'      => date('Y-m-d H:i:s'),
            'updated_at'      => date('Y-m-d H:i:s'),
        ];

        $row = array_merge($defaults, $data);

        try {
            return Capsule::table('mod_notreve_whatsapp_queue')->insertGetId($row);
        } catch (\Exception $e) {
            // client_name column may not exist yet on older installations — degrade gracefully.
            if (stripos($e->getMessage(), 'client_name') !== false) {
                unset($row['client_name']);
                return Capsule::table('mod_notreve_whatsapp_queue')->insertGetId($row);
            }
            throw $e;
        }
    }

    public static function getPending(int $limit = 20): array
    {
        $now = date('Y-m-d H:i:s');

        return Capsule::table('mod_notreve_whatsapp_queue')
            ->whereIn('status', ['pending', 'waiting_retry'])
            ->where('scheduled_at', '<=', $now)
            ->orderBy('priority')
            ->orderBy('scheduled_at')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    public static function markProcessing(int $id): void
    {
        Capsule::table('mod_notreve_whatsapp_queue')
            ->where('id', $id)
            ->update([
                'status'     => 'processing',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public static function markSent(int $id, int $attempts = 1): void
    {
        Capsule::table('mod_notreve_whatsapp_queue')
            ->where('id', $id)
            ->update([
                'status'       => 'sent',
                'attempts'     => $attempts,
                'processed_at' => date('Y-m-d H:i:s'),
                'updated_at'   => date('Y-m-d H:i:s'),
            ]);
    }

    public static function markFailed(int $id, string $error, int $attempts): void
    {
        Capsule::table('mod_notreve_whatsapp_queue')
            ->where('id', $id)
            ->update([
                'status'     => 'failed',
                'last_error' => $error,
                'attempts'   => $attempts,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public static function markWaitingRetry(int $id, string $error, int $attempts, int $delayMinutes = 30): void
    {
        $scheduledAt = date('Y-m-d H:i:s', strtotime("+{$delayMinutes} minutes"));

        Capsule::table('mod_notreve_whatsapp_queue')
            ->where('id', $id)
            ->update([
                'status'       => 'waiting_retry',
                'last_error'   => $error,
                'attempts'     => $attempts,
                'scheduled_at' => $scheduledAt,
                'updated_at'   => date('Y-m-d H:i:s'),
            ]);
    }

    public static function markCancelled(int $id): void
    {
        Capsule::table('mod_notreve_whatsapp_queue')
            ->where('id', $id)
            ->update([
                'status'     => 'cancelled',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public static function updatePhone(int $id, string $phone, ?string $ruleUsed = null, ?string $originalPhone = null): void
    {
        $payloadNote = [];
        if ($ruleUsed) {
            $payloadNote['phone_rule_used'] = $ruleUsed;
        }
        if ($originalPhone && $originalPhone !== $phone) {
            $payloadNote['phone_original_before_resolve'] = $originalPhone;
        }

        $update = [
            'phone'      => $phone,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if (!empty($payloadNote)) {
            try {
                $item = self::getById($id);
                $payload = [];
                if ($item && !empty($item->payload)) {
                    $decoded = @json_decode((string)$item->payload, true);
                    if (is_array($decoded)) {
                        $payload = $decoded;
                    }
                }
                $payload['_phone_resolver'] = $payloadNote;
                $update['payload'] = json_encode($payload);
            } catch (\Throwable $ignored) {}
        }

        Capsule::table('mod_notreve_whatsapp_queue')
            ->where('id', $id)
            ->update($update);
    }

    public static function requeue(int $id): void
    {
        Capsule::table('mod_notreve_whatsapp_queue')
            ->where('id', $id)
            ->update([
                'status'       => 'pending',
                'attempts'     => 0,
                'last_error'   => null,
                'scheduled_at' => date('Y-m-d H:i:s'),
                'updated_at'   => date('Y-m-d H:i:s'),
            ]);
    }

    public static function requeueByStatus(string $status): int
    {
        return Capsule::table('mod_notreve_whatsapp_queue')
            ->where('status', $status)
            ->update([
                'status'       => 'pending',
                'attempts'     => 0,
                'last_error'   => null,
                'scheduled_at' => date('Y-m-d H:i:s'),
                'updated_at'   => date('Y-m-d H:i:s'),
            ]);
    }

    public static function cancelByStatus(string $status): int
    {
        return Capsule::table('mod_notreve_whatsapp_queue')
            ->where('status', $status)
            ->update([
                'status'     => 'cancelled',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public static function getById(int $id): ?object
    {
        return Capsule::table('mod_notreve_whatsapp_queue')
            ->where('id', $id)
            ->first() ?: null;
    }

    public static function delete(int $id): void
    {
        Capsule::table('mod_notreve_whatsapp_queue')
            ->where('id', $id)
            ->delete();
    }

    public static function countPending(): int
    {
        return Capsule::table('mod_notreve_whatsapp_queue')
            ->whereIn('status', ['pending', 'waiting_retry'])
            ->count();
    }

    public static function getList(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $query = Capsule::table('mod_notreve_whatsapp_queue');

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['event_name'])) {
            $query->where('event_name', $filters['event_name']);
        }
        if (!empty($filters['client_id'])) {
            $query->where('client_id', (int) $filters['client_id']);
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
}
