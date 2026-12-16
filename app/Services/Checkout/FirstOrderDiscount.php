<?php

namespace App\Services\Checkout;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Setting;
use App\Support\Phone\PhoneNumber;

/**
 * The welcome discount for a customer's first order, from the shop settings
 * (Admin → Parametrlər → «İlk sifariş endirimi»):
 *
 *  - first_order.enabled    on or off; off until the owner switches it on
 *  - first_order.percent    how many percent off the products cost
 *  - first_order.min_total  the products must cost at least this much
 *
 * "First order" means the phone number has no order yet that was not
 * cancelled. The amount is always worked out again on the server when the
 * order is placed, so what the browser shows can never decide the price.
 */
class FirstOrderDiscount
{
    public const REASON = 'first_order';

    public function enabled(): bool
    {
        return (bool) Setting::get('first_order.enabled') && $this->percent() > 0;
    }

    /** Whole percent off, 1-90; 0 when nothing is set. */
    public function percent(): int
    {
        $percent = (int) round((float) Setting::get('first_order.percent'));

        return max(0, min(90, $percent));
    }

    /** @return int the products must cost at least this much, in qəpik */
    public function minimumSubtotal(): int
    {
        $value = Setting::get('first_order.min_total');

        return is_numeric($value) ? max(0, (int) round(((float) $value) * 100)) : 0;
    }

    /** Whether this phone number has never ordered before. */
    public function eligiblePhone(PhoneNumber $phone): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        $customer = Customer::query()->where('phone_e164', $phone->e164())->first();

        return $customer === null || ! $this->hasOrdered($customer);
    }

    /**
     * The discount for an order being placed, in qəpik. Zero whenever the
     * discount is off, the basket is too small, or the customer has ordered
     * before.
     */
    public function forCheckout(Customer $customer, int $subtotalQepik): int
    {
        if (! $this->enabled() || $subtotalQepik < $this->minimumSubtotal() || $this->hasOrdered($customer)) {
            return 0;
        }

        return $this->amount($subtotalQepik);
    }

    /** The amount the given percentage takes off, rounded down to the qəpik. */
    public function amount(int $subtotalQepik): int
    {
        $amount = (int) floor($subtotalQepik * $this->percent() / 100);

        // Never more than the basket itself.
        return max(0, min($subtotalQepik, $amount));
    }

    /**
     * What the storefront needs to show the offer: nothing is personal here,
     * so it is safe in a page everyone sees.
     *
     * @return array{enabled: bool, percent: int, min_total: float}
     */
    public function publicTerms(): array
    {
        return [
            'enabled' => $this->enabled(),
            'percent' => $this->percent(),
            'min_total' => $this->minimumSubtotal() / 100,
        ];
    }

    /** An order that was not cancelled counts as "has ordered before". */
    private function hasOrdered(Customer $customer): bool
    {
        if (! $customer->exists) {
            return false;
        }

        return Order::query()
            ->where('customer_id', $customer->getKey())
            ->where('status', '!=', 'cancelled')
            ->exists();
    }
}
