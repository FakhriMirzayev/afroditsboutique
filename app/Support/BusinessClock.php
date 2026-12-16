<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The shop's calendar. Timestamps are stored in UTC, but "today", an event's
 * date and "days left" are business dates in the shop's own time zone
 * (crm.timezone, Asia/Baku). All business date maths goes through here.
 */
final class BusinessClock
{
    public static function timezone(): string
    {
        return (string) config('crm.timezone', 'Asia/Baku');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    public static function today(): CarbonImmutable
    {
        return self::now()->startOfDay();
    }

    /** A Y-m-d calendar date as midnight in the business zone. */
    public static function date(string $ymd): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $ymd, self::timezone());
    }
}
