<?php

namespace App\Support\Crm;

use App\Support\BusinessClock;
use Carbon\CarbonInterface;

/** Azerbaijani names and labels for business dates shown in the admin panel. */
final class Calendar
{
    private const MONTHS = [
        1 => 'Yanvar', 2 => 'Fevral', 3 => 'Mart', 4 => 'Aprel', 5 => 'May', 6 => 'İyun',
        7 => 'İyul', 8 => 'Avqust', 9 => 'Sentyabr', 10 => 'Oktyabr', 11 => 'Noyabr', 12 => 'Dekabr',
    ];

    /** @return array<int, string> month number => name */
    public static function months(): array
    {
        return self::MONTHS;
    }

    public static function month(int $month): string
    {
        return self::MONTHS[$month] ?? (string) $month;
    }

    public static function monthShort(int $month): string
    {
        return mb_substr(self::month($month), 0, 3);
    }

    /** "25 oktyabr" */
    public static function dayMonth(int $day, int $month): string
    {
        return $day . ' ' . mb_strtolower(self::month($month));
    }

    /** "25 oktyabr 2026" for a calendar date (string Y-m-d or Carbon). */
    public static function date(CarbonInterface|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '—';
        }

        $date = is_string($date) ? BusinessClock::date(substr($date, 0, 10)) : $date;

        return self::dayMonth((int) $date->format('j'), (int) $date->format('n')) . ' ' . $date->format('Y');
    }

    /** "12.10.2026 18:45" in the business time zone, for a stored UTC timestamp. */
    public static function dateTime(?CarbonInterface $moment): string
    {
        return $moment ? $moment->copy()->setTimezone(BusinessClock::timezone())->format('d.m.Y H:i') : '—';
    }

    /**
     * "2026-cı", "2027-ci", "2030-cu": the short ordinal, with the suffix
     * following the vowel harmony of the number's last spoken word.
     */
    public static function ordinal(int $number): string
    {
        $units = [1 => 'ci', 2 => 'ci', 3 => 'cü', 4 => 'cü', 5 => 'ci', 6 => 'cı', 7 => 'ci', 8 => 'ci', 9 => 'cu'];
        $tens = [1 => 'cu', 2 => 'ci', 3 => 'cu', 4 => 'cı', 5 => 'ci', 6 => 'cı', 7 => 'ci', 8 => 'ci', 9 => 'cı'];

        $suffix = match (true) {
            $number % 10 !== 0 => $units[abs($number) % 10],
            $number % 100 !== 0 => $tens[intdiv(abs($number) % 100, 10)],
            $number % 1000 !== 0 => 'cü',
            default => 'ci',
        };

        return $number . '-' . $suffix;
    }

    /** "bu gün", "sabah", "5 gün qalıb" */
    public static function daysLeft(?int $days): string
    {
        return match (true) {
            $days === null => '—',
            $days === 0 => 'bu gün',
            $days === 1 => 'sabah',
            $days > 1 => $days . ' gün qalıb',
            default => abs($days) . ' gün keçib',
        };
    }
}
