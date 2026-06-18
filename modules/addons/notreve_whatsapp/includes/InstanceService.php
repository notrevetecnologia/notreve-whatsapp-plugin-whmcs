<?php

namespace NotreveWhatsapp;

use Illuminate\Database\Capsule\Manager as Capsule;

class InstanceService
{
    public static function getAll(): array
    {
        return Capsule::table('mod_notreve_whatsapp_instances')
            ->orderBy('priority')
            ->orderBy('name')
            ->get()
            ->toArray();
    }

    public static function getEnabled(): array
    {
        return Capsule::table('mod_notreve_whatsapp_instances')
            ->where('enabled', 1)
            ->orderBy('priority')
            ->get()
            ->toArray();
    }

    public static function getById(int $id): ?object
    {
        return Capsule::table('mod_notreve_whatsapp_instances')
            ->where('id', $id)
            ->first() ?: null;
    }

    public static function create(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        return Capsule::table('mod_notreve_whatsapp_instances')->insertGetId(array_merge($data, [
            'created_at' => $now,
            'updated_at' => $now,
        ]));
    }

    public static function update(int $id, array $data): void
    {
        Capsule::table('mod_notreve_whatsapp_instances')
            ->where('id', $id)
            ->update(array_merge($data, ['updated_at' => date('Y-m-d H:i:s')]));
    }

    public static function delete(int $id): void
    {
        Capsule::table('mod_notreve_whatsapp_instances')
            ->where('id', $id)
            ->delete();
    }

    public static function updateStatus(int $id, string $status, ?string $lastError = null): void
    {
        $update = [
            'status'               => $status,
            'last_health_check_at' => date('Y-m-d H:i:s'),
            'updated_at'           => date('Y-m-d H:i:s'),
        ];
        if ($lastError !== null) {
            $update['last_error'] = $lastError;
        }
        Capsule::table('mod_notreve_whatsapp_instances')
            ->where('id', $id)
            ->update($update);
    }

    public static function countActive(): int
    {
        return Capsule::table('mod_notreve_whatsapp_instances')
            ->where('enabled', 1)
            ->count();
    }
}
