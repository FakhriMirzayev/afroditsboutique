<?php

namespace App\Services\Crm;

use App\Models\Customer;
use App\Models\Order;

/**
 * Order statistics cached on the customer row. Always recalculated from the
 * orders table, never incremented, so the numbers cannot drift.
 *
 *  - orders_count / first & last order: every order that is not cancelled
 *  - completed_orders_count / total_spent: completed orders only
 */
class CustomerStatsService
{
    public function recalculate(Customer|int $customer): void
    {
        $customerId = $customer instanceof Customer ? $customer->getKey() : $customer;

        $row = Order::query()
            ->where('customer_id', $customerId)
            ->selectRaw("SUM(CASE WHEN status <> 'cancelled' THEN 1 ELSE 0 END) AS orders_count")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_orders_count")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN total_price ELSE 0 END) AS total_spent")
            ->selectRaw("MIN(CASE WHEN status <> 'cancelled' THEN created_at END) AS first_order_at")
            ->selectRaw("MAX(CASE WHEN status <> 'cancelled' THEN created_at END) AS last_order_at")
            ->toBase()
            ->first();

        Customer::whereKey($customerId)->update([
            'orders_count' => (int) ($row->orders_count ?? 0),
            'completed_orders_count' => (int) ($row->completed_orders_count ?? 0),
            'total_spent' => round((float) ($row->total_spent ?? 0), 2),
            'first_order_at' => $row->first_order_at,
            'last_order_at' => $row->last_order_at,
        ]);

        if ($customer instanceof Customer) {
            $customer->refresh();
        }
    }

    /** Safety net for the nightly scheduler. Returns the number of customers processed. */
    public function recalculateAll(): int
    {
        $count = 0;

        Customer::query()->select('id')->chunkById(500, function ($customers) use (&$count) {
            foreach ($customers as $customer) {
                $this->recalculate($customer->id);
                $count++;
            }
        });

        return $count;
    }
}
