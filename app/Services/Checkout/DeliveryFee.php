<?php

namespace App\Services\Checkout;

use App\Models\Setting;

/**
 * Delivery fee charged by the server, from the shop settings:
 *  - delivery.fee            fee in AZN; empty = no fee
 *  - delivery.free_threshold orders whose products cost at least this much
 *                            are delivered free; empty = no free delivery
 *
 * Both are empty until the owner sets the real delivery terms, so for now
 * the stored total is the products only - exactly as before.
 */
class DeliveryFee
{
    /** @return int fee in qəpik */
    public function forSubtotal(int $subtotalQepik): int
    {
        $fee = $this->toQepik(Setting::get('delivery.fee'));

        if ($fee === null || $fee <= 0) {
            return 0;
        }

        $threshold = $this->toQepik(Setting::get('delivery.free_threshold'));

        if ($threshold !== null && $subtotalQepik >= $threshold) {
            return 0;
        }

        return $fee;
    }

    private function toQepik(mixed $amount): ?int
    {
        if ($amount === null || $amount === '' || ! is_numeric($amount)) {
            return null;
        }

        return (int) round(((float) $amount) * 100);
    }
}
