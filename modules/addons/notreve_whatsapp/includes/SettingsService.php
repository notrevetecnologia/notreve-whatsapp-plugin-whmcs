<?php

namespace NotreveWhatsapp;

use Illuminate\Database\Capsule\Manager as Capsule;

class SettingsService
{
    private static array $cache = [];

    public static function get(string $key, $default = null)
    {
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        try {
            $row = Capsule::table('mod_notreve_whatsapp_settings')
                ->where('setting_key', $key)
                ->first();
        } catch (\Throwable $e) {
            // Table may not exist yet (before activation)
            return $default;
        }

        $value = $row ? $row->setting_value : $default;
        self::$cache[$key] = $value;

        return $value;
    }

    public static function set(string $key, $value): void
    {
        $now = date('Y-m-d H:i:s');

        $exists = Capsule::table('mod_notreve_whatsapp_settings')
            ->where('setting_key', $key)
            ->exists();

        if ($exists) {
            Capsule::table('mod_notreve_whatsapp_settings')
                ->where('setting_key', $key)
                ->update(['setting_value' => $value, 'updated_at' => $now]);
        } else {
            Capsule::table('mod_notreve_whatsapp_settings')->insert([
                'setting_key'   => $key,
                'setting_value' => $value,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        }

        self::$cache[$key] = $value;
    }

    public static function setMany(array $data): void
    {
        foreach ($data as $key => $value) {
            self::set($key, $value);
        }
    }

    public static function getAll(): array
    {
        try {
            $rows = Capsule::table('mod_notreve_whatsapp_settings')->get();
        } catch (\Throwable $e) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            $result[$row->setting_key] = $row->setting_value;
            self::$cache[$row->setting_key] = $row->setting_value;
        }
        return $result;
    }

    public static function isEnabled(): bool
    {
        return (bool) self::get('plugin_enabled', '0');
    }

    public static function isQueueEnabled(): bool
    {
        return (bool) self::get('queue_enabled', '1');
    }

    public static function isDebugMode(): bool
    {
        return (bool) self::get('debug_mode', '0');
    }

    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
