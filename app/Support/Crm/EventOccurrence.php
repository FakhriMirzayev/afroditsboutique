<?php

namespace App\Support\Crm;

use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Next occurrence of a special day stored as month + day (+ year when the
 * event happens only once).
 *
 * - Recurring: this year's date, or next year's if it has already passed.
 *   29 February falls on 28 February in years that are not leap years, so a
 *   reminder never lands after the birthday.
 * - One-off: its full date while it is today or later, otherwise null.
 */
final class EventOccurrence
{
    private const DAYS_IN_MONTH = [1 => 31, 2 => 29, 3 => 31, 4 => 30, 5 => 31, 6 => 30, 7 => 31, 8 => 31, 9 => 30, 10 => 31, 11 => 30, 12 => 31];

    public static function next(int $month, int $day, ?int $year, bool $recurring, ?CarbonInterface $today = null): ?CarbonImmutable
    {
        $today = self::normalise($today ?? BusinessClock::today());

        if (! self::isValidDate($month, $day, $recurring ? null : $year)) {
            return null;
        }

        if (! $recurring) {
            $date = self::on($year, $month, $day);

            return $date->lessThan($today) ? null : $date;
        }

        $candidate = self::on($today->year, $month, $day);

        if ($candidate->lessThan($today)) {
            $candidate = self::on($today->year + 1, $month, $day);
        }

        return $candidate;
    }

    /** Whole days from today until the date (0 = today). */
    public static function daysUntil(CarbonInterface $date, ?CarbonInterface $today = null): int
    {
        $today = self::normalise($today ?? BusinessClock::today());

        return (int) round($today->diffInDays(self::normalise($date), false));
    }

    /**
     * Month/day validity. Without a year, 29 February is allowed (recurring
     * events); with a year it must exist in that year. 30 February never does.
     */
    public static function isValidDate(int $month, int $day, ?int $year = null): bool
    {
        if ($month < 1 || $month > 12 || $day < 1) {
            return false;
        }

        if ($year !== null) {
            return $year >= 1900 && $year <= 2200 && checkdate($month, $day, $year);
        }

        return $day <= self::DAYS_IN_MONTH[$month];
    }

    private static function on(int $year, int $month, int $day): CarbonImmutable
    {
        if ($month === 2 && $day === 29 && ! checkdate(2, 29, $year)) {
            $day = 28;
        }

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, BusinessClock::timezone());
    }

    /** The same calendar date as midnight in the business zone. */
    private static function normalise(CarbonInterface $date): CarbonImmutable
    {
        return BusinessClock::date($date->format('Y-m-d'));
    }
}
