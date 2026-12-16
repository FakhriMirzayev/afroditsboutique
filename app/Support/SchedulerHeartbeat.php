<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The scheduler writes the time every minute; the admin panel warns when
 * it is missing or old (the hosting cron stopped, so nothing is sent).
 */
final class SchedulerHeartbeat
{
    private const KEY = 'scheduler:heartbeat';

    public static function beat(): void
    {
        Cache::forever(self::KEY, now()->getTimestamp());
    }

    public static function last(): ?CarbonImmutable
    {
        $timestamp = Cache::get(self::KEY);

        return is_numeric($timestamp) ? CarbonImmutable::createFromTimestamp((int) $timestamp) : null;
    }

    public static function isStale(): bool
    {
        $last = self::last();

        return $last === null || $last->lt(now()->subMinutes((int) config('messaging.heartbeat_warning_minutes', 10)));
    }
}
