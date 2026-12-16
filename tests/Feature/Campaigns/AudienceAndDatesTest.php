<?php

namespace Tests\Feature\Campaigns;

use App\Enums\AudienceType;
use App\Enums\ConsentPurpose;
use App\Enums\CustomerStatus;
use App\Enums\HolidayDateType;
use App\Models\Customer;
use App\Models\Order;
use App\Services\Campaigns\AudienceBuilder;
use App\Services\Campaigns\OccurrenceCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MessagingTestCase;

/**
 * Holiday dates (Baku time) and the four audiences an administrator can
 * choose from. Everyone in an audience must have marketing consent in force.
 */
class AudienceAndDatesTest extends MessagingTestCase
{
    use RefreshDatabase;

    private function dates(): OccurrenceCalculator
    {
        return app(OccurrenceCalculator::class);
    }

    private function audience(): AudienceBuilder
    {
        return app(AudienceBuilder::class);
    }

    private function order(Customer $customer, string $deliveryDate, string $createdAt, string $status = 'completed'): Order
    {
        $order = Order::create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->full_name,
            'customer_phone' => $customer->phone_e164,
            'delivery_address' => 'Bakı, Test küçəsi 1',
            'delivery_date' => $deliveryDate,
            'delivery_time' => '10:00 - 12:00',
            'total_price' => 75,
            'status' => $status,
        ]);

        $order->forceFill(['created_at' => CarbonImmutable::parse($createdAt, 'Asia/Baku')->utc()])->save();

        return $order;
    }

    public function test_a_fixed_holiday_moves_to_next_year_once_it_has_passed(): void
    {
        $holiday = $this->holiday(['month' => 3, 'day' => 8]);

        // "Today" is 13 October 2026.
        $this->assertSame('2027-03-08', $this->dates()->next($holiday)->format('Y-m-d'));
        $this->assertSame('2026-03-08', $this->dates()->inYear($holiday, 2026)->format('Y-m-d'));

        $newYear = $this->holiday(['name' => 'Yeni il', 'month' => 12, 'day' => 31]);
        $this->assertSame('2026-12-31', $this->dates()->next($newYear)->format('Y-m-d'));

        // The holiday itself still counts as its own date.
        $today = $this->holiday(['name' => 'Bu gün', 'month' => 10, 'day' => 13]);
        $this->assertSame('2026-10-13', $this->dates()->next($today)->format('Y-m-d'));
    }

    public function test_29_february_falls_on_28_february_in_ordinary_years(): void
    {
        $holiday = $this->holiday(['name' => 'Uzun il', 'month' => 2, 'day' => 29]);

        $this->assertSame('2027-02-28', $this->dates()->inYear($holiday, 2027)->format('Y-m-d'));
        $this->assertSame('2028-02-29', $this->dates()->inYear($holiday, 2028)->format('Y-m-d'));
    }

    public function test_a_moving_holiday_has_only_the_dates_the_admin_entered(): void
    {
        $holiday = $this->holiday([
            'name' => 'Novruz bayramı',
            'date_type' => HolidayDateType::Variable,
            'month' => null,
            'day' => null,
        ]);

        $this->assertNull($this->dates()->next($holiday));
        $this->assertNull($this->dates()->inYear($holiday, 2027));

        $holiday->dates()->create(['year' => 2026, 'date' => '2026-03-20']);
        $holiday->dates()->create(['year' => 2027, 'date' => '2027-03-21']);

        $this->assertSame('2027-03-21', $this->dates()->next($holiday->fresh())->format('Y-m-d'));
        $this->assertSame(['2026-03-20'], array_map(
            fn (CarbonImmutable $date) => $date->format('Y-m-d'),
            $this->dates()->past($holiday->fresh()),
        ));
    }

    public function test_the_send_moment_and_the_deadline_are_baku_time(): void
    {
        $date = CarbonImmutable::parse('2027-03-08', 'Asia/Baku');

        $this->assertSame(
            '2027-03-06 09:30:00',
            $this->dates()->sendMoment($date, 2, '09:30')->format('Y-m-d H:i:s'),
        );
        $this->assertSame(
            '2027-03-08 23:59:59',
            $this->dates()->deadline($date)->format('Y-m-d H:i:s'),
        );
        // The stored instant is UTC: four hours earlier.
        $this->assertSame('2027-03-06 05:30:00', $this->dates()->sendMoment($date, 2, '09:30')->utc()->format('Y-m-d H:i:s'));
    }

    public function test_everyone_with_marketing_consent_is_in_the_first_audience_and_nobody_else(): void
    {
        $willing = $this->customer();
        $this->customer(['phone_e164' => '+994502222222'], []);
        $this->customer(['phone_e164' => '+994503333333'], [ConsentPurpose::EventReminders]);
        $this->customer(['phone_e164' => '+994504444444', 'status' => CustomerStatus::Blocked]);
        $this->customer(['phone_e164' => '+994505555555', 'status' => CustomerStatus::Anonymized]);

        $campaign = $this->campaign(['audience_type' => AudienceType::AllMarketing]);

        $this->assertSame(1, $this->audience()->count($campaign));
        $this->assertSame([$willing->id], $this->audience()->query($campaign)->pluck('customers.id')->all());
    }

    public function test_the_date_range_audience_counts_only_orders_in_the_range(): void
    {
        $inside = $this->customer();
        $outside = $this->customer(['phone_e164' => '+994502222222']);
        $cancelled = $this->customer(['phone_e164' => '+994503333333']);

        $this->order($inside, '2026-03-08', '2026-03-05 12:00:00');
        $this->order($outside, '2026-05-01', '2026-05-01 12:00:00');
        $this->order($cancelled, '2026-03-07', '2026-03-06 12:00:00', 'cancelled');

        $campaign = $this->campaign([
            'audience_type' => AudienceType::OrderedBetween,
            'audience_filters' => ['from' => '2026-03-01', 'to' => '2026-03-10'],
        ]);

        $this->assertSame([$inside->id], $this->audience()->query($campaign)->pluck('customers.id')->all());

        // Without dates the audience is empty, never "everybody".
        $broken = $this->campaign([
            'name' => 'Tarixsiz',
            'audience_type' => AudienceType::OrderedBetween,
            'audience_filters' => null,
        ]);
        $this->assertSame(0, $this->audience()->count($broken));
    }

    public function test_the_holiday_audience_takes_orders_delivered_around_the_holiday_in_earlier_years(): void
    {
        $holiday = $this->holiday();

        $lastYear = $this->customer();
        $justBefore = $this->customer(['phone_e164' => '+994502222222']);
        $tooEarly = $this->customer(['phone_e164' => '+994503333333']);

        $this->order($lastYear, '2026-03-08', '2026-03-07 10:00:00');
        $this->order($justBefore, '2026-03-06', '2026-03-05 10:00:00');
        $this->order($tooEarly, '2026-03-01', '2026-02-28 10:00:00');

        $campaign = $this->campaign([
            'holiday_id' => $holiday->getKey(),
            'audience_type' => AudienceType::OrderedForHoliday,
            'audience_filters' => ['holiday_id' => $holiday->getKey(), 'window_days' => 3],
        ]);

        $ids = $this->audience()->query($campaign)->pluck('customers.id')->all();
        sort($ids);

        $this->assertSame([$lastYear->id, $justBefore->id], $ids);
    }

    public function test_the_selected_audience_is_exactly_the_chosen_customers(): void
    {
        $chosen = $this->customer();
        $this->customer(['phone_e164' => '+994502222222']);

        $campaign = $this->campaign(['audience_type' => AudienceType::Selected]);

        // Nobody chosen yet: nothing is sent to anyone.
        $this->assertSame(0, $this->audience()->count($campaign));

        $campaign->selectedCustomers()->attach($chosen->getKey(), ['created_at' => now()]);

        $this->assertSame([$chosen->id], $this->audience()->query($campaign->fresh())->pluck('customers.id')->all());
    }

    public function test_a_customer_who_got_a_marketing_message_today_is_left_out_while_the_gap_lasts(): void
    {
        $customer = $this->customer();
        $campaign = $this->campaign();

        \App\Models\Message::create([
            'customer_id' => $customer->getKey(),
            'purpose' => ConsentPurpose::Marketing,
            'to_e164' => $customer->phone_e164,
            'payload' => ['to' => '994501234567'],
            'status' => \App\Enums\MessageStatus::Sent,
            'sent_at' => now()->subDay(),
            'attempts' => 1,
            'idempotency_key' => 'test:yesterday',
        ]);

        $this->assertSame(0, $this->audience()->query($campaign, 3)->count());
        // Without the limit (the count shown in the panel) they are in it.
        $this->assertSame(1, $this->audience()->count($campaign));

        $this->travelTo(CarbonImmutable::parse('2026-10-17 09:00:00', 'Asia/Baku'));
        $this->assertSame(1, $this->audience()->query($campaign, 3)->count());
    }
}
