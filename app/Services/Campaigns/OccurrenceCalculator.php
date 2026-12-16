<?php

namespace App\Services\Campaigns;

use App\Models\Holiday;
use App\Models\HolidayDate;
use App\Support\BusinessClock;
use App\Support\Crm\EventOccurrence;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Holiday dates and send moments, all in the shop's time zone (Asia/Baku).
 * Stored instants are converted to UTC by the callers (->utc()).
 *
 *  - fixed holiday: its month/day this year, or next year once it passed;
 *    29 February falls on 28 February in other years
 *  - variable holiday: only a date the admin entered for that year
 */
final class OccurrenceCalculator
{
    /** The holiday's next date, today included. */
    public function next(Holiday $holiday, ?CarbonInterface $today = null): ?CarbonImmutable
    {
        $today = BusinessClock::date(($today ?? BusinessClock::today())->format('Y-m-d'));

        if ($holiday->isFixed()) {
            return $holiday->month && $holiday->day
                ? EventOccurrence::next((int) $holiday->month, (int) $holiday->day, null, true, $today)
                : null;
        }

        $date = HolidayDate::query()
            ->where('holiday_id', $holiday->getKey())
            ->where('date', '>=', $today->format('Y-m-d'))
            ->orderBy('date')
            ->first();

        return $date?->day();
    }

    /** The holiday's date in a given year, if known. */
    public function inYear(Holiday $holiday, int $year): ?CarbonImmutable
    {
        if ($holiday->isFixed()) {
            if (! $holiday->month || ! $holiday->day || ! EventOccurrence::isValidDate((int) $holiday->month, (int) $holiday->day)) {
                return null;
            }

            $day = (int) $holiday->day;

            if ((int) $holiday->month === 2 && $day === 29 && ! checkdate(2, 29, $year)) {
                $day = 28;
            }

            return CarbonImmutable::create($year, (int) $holiday->month, $day, 0, 0, 0, BusinessClock::timezone());
        }

        return HolidayDate::query()->where('holiday_id', $holiday->getKey())->where('year', $year)->first()?->day();
    }

    /**
     * The holiday's dates before today, newest first.
     *
     * @return list<CarbonImmutable>
     */
    public function past(Holiday $holiday, ?CarbonInterface $today = null, int $years = 10): array
    {
        $today = BusinessClock::date(($today ?? BusinessClock::today())->format('Y-m-d'));
        $dates = [];

        if ($holiday->isFixed()) {
            for ($year = $today->year; $year >= $today->year - $years; $year--) {
                $date = $this->inYear($holiday, $year);

                if ($date && $date->lt($today)) {
                    $dates[] = $date;
                }
            }

            return $dates;
        }

        return HolidayDate::query()
            ->where('holiday_id', $holiday->getKey())
            ->where('date', '<', $today->format('Y-m-d'))
            ->orderByDesc('date')
            ->limit($years + 1)
            ->get()
            ->map(fn (HolidayDate $date) => $date->day())
            ->all();
    }

    /** N days before the holiday at HH:MM, Baku time. */
    public function sendMoment(CarbonImmutable $holidayDate, int $daysBefore, string $time): CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $time) + [0, 0]);

        return BusinessClock::date($holidayDate->format('Y-m-d'))
            ->subDays(max(0, $daysBefore))
            ->setTime($hour, $minute);
    }

    /** Nothing is sent for this date after the holiday day ends (Baku). */
    public function deadline(CarbonImmutable $holidayDate): CarbonImmutable
    {
        return BusinessClock::date($holidayDate->format('Y-m-d'))->endOfDay();
    }
}
