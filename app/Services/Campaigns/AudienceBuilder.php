<?php

namespace App\Services\Campaigns;

use App\Enums\AudienceType;
use App\Enums\ConsentPurpose;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Holiday;
use App\Services\Messaging\SendPolicy;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who a campaign goes to. Every audience is narrowed by SendPolicy first:
 * active customers with a WhatsApp number and marketing consent in force.
 * Each customer appears once, however many orders they have.
 */
final class AudienceBuilder
{
    public function __construct(
        private readonly SendPolicy $policy,
        private readonly OccurrenceCalculator $dates,
    ) {
    }

    /** @param int $gapDays the frequency limit to apply (0 = ignore it) */
    public function query(Campaign $campaign, int $gapDays = 0): Builder
    {
        $query = $this->policy->eligibleCustomers(Customer::query(), ConsentPurpose::Marketing, $gapDays);

        return match ($campaign->audience_type) {
            AudienceType::AllMarketing => $query,
            AudienceType::OrderedBetween => $this->orderedBetween($query, $campaign),
            AudienceType::OrderedForHoliday => $this->orderedForHoliday($query, $campaign),
            AudienceType::Selected => $query->whereIn('customers.id', fn ($sub) => $sub
                ->select('customer_id')
                ->from('campaign_customers')
                ->where('campaign_id', $campaign->getKey())),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** How many customers the campaign would reach now (without the frequency limit). */
    public function count(Campaign $campaign): int
    {
        return $this->query($campaign)->count();
    }

    private function orderedBetween(Builder $query, Campaign $campaign): Builder
    {
        $from = $this->date($campaign->filter('from'));
        $to = $this->date($campaign->filter('to'));

        if (! $from || ! $to || $from > $to) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('orders', fn (Builder $orders) => $orders
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [
                BusinessClock::date($from)->utc(),
                BusinessClock::date($to)->endOfDay()->utc(),
            ]));
    }

    /**
     * Orders delivered on the holiday, or up to N days before it, in
     * earlier years (cancelled orders do not count).
     */
    private function orderedForHoliday(Builder $query, Campaign $campaign): Builder
    {
        $holiday = Holiday::query()->find((int) ($campaign->filter('holiday_id') ?: $campaign->holiday_id));
        $window = max(0, min(14, (int) ($campaign->filter('window_days') ?? config('messaging.campaigns.holiday_order_window_days', 3))));
        $dates = $holiday ? $this->dates->past($holiday) : [];

        if ($dates === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('orders', fn (Builder $orders) => $orders
            ->where('status', '!=', 'cancelled')
            ->where(function (Builder $windows) use ($dates, $window) {
                foreach ($dates as $date) {
                    // The holiday day itself counts: delivery_date is stored
                    // with a time, so the window ends at the end of that day.
                    $windows->orWhereBetween('delivery_date', [
                        $date->subDays($window)->startOfDay(),
                        $date->endOfDay(),
                    ]);
                }
            }));
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
            ? $value
            : null;
    }
}
