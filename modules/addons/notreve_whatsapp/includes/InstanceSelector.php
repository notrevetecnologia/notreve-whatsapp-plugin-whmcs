<?php

namespace NotreveWhatsapp;

use Illuminate\Database\Capsule\Manager as Capsule;

class InstanceSelector
{
    /**
     * Select the best available instance for sending a message.
     *
     * Priority:
     * 1. Preferred instance (if set and available)
     * 2. Instances with allowed_events matching the event
     * 3. Weighted random among eligible instances
     */
    public static function select(string $eventName, ?int $preferredInstanceId = null): ?object
    {
        $instances = InstanceService::getEnabled();

        if (empty($instances)) {
            LogService::debug('InstanceSelector: nenhuma instância habilitada.');
            return null;
        }

        // Filter by allowed_events
        $eligible = array_filter($instances, function ($inst) use ($eventName) {
            if (empty($inst->allowed_events)) {
                return true;
            }
            $allowed = array_map('trim', explode(',', $inst->allowed_events));
            return in_array($eventName, $allowed, true);
        });

        // Fallback: if all instances have explicit allowed_events that exclude this event,
        // use any enabled instance rather than failing — event routing is advisory, not blocking.
        if (empty($eligible)) {
            LogService::debug('InstanceSelector: nenhuma instância configurada para o evento "' . $eventName . '", usando qualquer instância disponível como fallback.');
            $eligible = $instances;
        }

        // Filter by rate limits
        $eligible = array_filter($eligible, function ($inst) {
            return self::isWithinLimits($inst);
        });

        if (empty($eligible)) {
            LogService::debug('InstanceSelector: todas as instâncias elegíveis atingiram o limite de rate (minute_limit / daily_limit).');
            return null;
        }

        // Try preferred instance first
        if ($preferredInstanceId) {
            foreach ($eligible as $inst) {
                if ((int) $inst->id === $preferredInstanceId) {
                    return $inst;
                }
            }
        }

        // Weighted selection
        return self::weightedRandom(array_values($eligible));
    }

    private static function isWithinLimits(object $instance): bool
    {
        $now = date('Y-m-d H:i:s');

        if (!empty($instance->minute_limit) && (int) $instance->minute_limit > 0) {
            $sentLastMinute = Capsule::table('mod_notreve_whatsapp_logs')
                ->where('instance_id', $instance->id)
                ->where('status', 'sent')
                ->where('sent_at', '>=', date('Y-m-d H:i:s', strtotime('-1 minute')))
                ->count();

            if ($sentLastMinute >= (int) $instance->minute_limit) {
                return false;
            }
        }

        if (!empty($instance->daily_limit) && (int) $instance->daily_limit > 0) {
            $sentToday = Capsule::table('mod_notreve_whatsapp_logs')
                ->where('instance_id', $instance->id)
                ->where('status', 'sent')
                ->where('sent_at', '>=', date('Y-m-d 00:00:00'))
                ->count();

            if ($sentToday >= (int) $instance->daily_limit) {
                return false;
            }
        }

        return true;
    }

    private static function weightedRandom(array $instances): ?object
    {
        $totalWeight = array_sum(array_column($instances, 'weight'));

        if ($totalWeight <= 0) {
            return $instances[array_rand($instances)];
        }

        $rand = mt_rand(1, $totalWeight);
        $cumulative = 0;

        foreach ($instances as $inst) {
            $cumulative += (int) max(1, $inst->weight);
            if ($rand <= $cumulative) {
                return $inst;
            }
        }

        return $instances[0];
    }
}
