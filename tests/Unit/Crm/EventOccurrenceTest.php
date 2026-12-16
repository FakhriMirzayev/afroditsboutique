<?php

namespace Tests\Unit\Crm;

use App\Support\BusinessClock;
use App\Support\Crm\EventOccurrence;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EventOccurrenceTest extends TestCase
{
    private static function day(string $ymd): CarbonImmutable
    {
        return CarbonImmutable::parse($ymd, 'Asia/Baku');
    }

    public static function occurrences(): array
    {
        return [
            // month, day, year, recurring, today, expected next, days left
            'a week before' => [10, 25, null, true, '2027-10-18', '2027-10-25', 7],
            'on the day' => [10, 25, null, true, '2027-10-25', '2027-10-25', 0],
            'the day after' => [10, 25, null, true, '2027-10-26', '2028-10-25', 365],
            '29 Feb in a common year' => [2, 29, null, true, '2027-02-20', '2027-02-28', 8],
            '29 Feb in a leap year' => [2, 29, null, true, '2028-02-20', '2028-02-29', 9],
            '29 Feb after it passed' => [2, 29, null, true, '2027-03-01', '2028-02-29', 365],
            'one-off still ahead' => [10, 25, 2027, false, '2027-10-01', '2027-10-25', 24],
            'one-off passed' => [10, 25, 2026, false, '2027-01-01', null, null],
        ];
    }

    #[DataProvider('occurrences')]
    public function test_next_occurrence(int $month, int $day, ?int $year, bool $recurring, string $today, ?string $expected, ?int $daysLeft): void
    {
        $next = EventOccurrence::next($month, $day, $year, $recurring, self::day($today));

        $this->assertSame($expected, $next?->format('Y-m-d'));

        if ($next) {
            $this->assertSame($daysLeft, EventOccurrence::daysUntil($next, self::day($today)));
        }
    }

    public function test_today_is_the_baku_date_not_the_utc_date(): void
    {
        // 21:30 UTC on 17 October is already 01:30 on 18 October in Baku.
        $this->travelTo(CarbonImmutable::parse('2027-10-17 21:30:00', 'UTC'));

        $this->assertSame('2027-10-18', BusinessClock::today()->format('Y-m-d'));

        $next = EventOccurrence::next(10, 25, null, true);

        $this->assertSame('2027-10-25', $next->format('Y-m-d'));
        $this->assertSame(7, EventOccurrence::daysUntil($next));
    }

    public function test_date_validity(): void
    {
        $this->assertTrue(EventOccurrence::isValidDate(2, 29));
        $this->assertFalse(EventOccurrence::isValidDate(2, 30));
        $this->assertFalse(EventOccurrence::isValidDate(4, 31));
        $this->assertFalse(EventOccurrence::isValidDate(13, 1));
        $this->assertTrue(EventOccurrence::isValidDate(2, 29, 2028));
        $this->assertFalse(EventOccurrence::isValidDate(2, 29, 2027));
    }
}
