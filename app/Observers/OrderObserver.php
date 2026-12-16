<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\AuditLogger;
use App\Services\Crm\CustomerStatsService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Keeps customer statistics in step with orders and records status changes.
 * Order status has several entry points (dashboard panel, orders page,
 * future integrations), so this is the one place that sees all of them.
 * Runs after the surrounding transaction commits.
 */
class OrderObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private readonly CustomerStatsService $stats,
        private readonly AuditLogger $audit,
    ) {
    }

    public function created(Order $order): void
    {
        $this->refresh($order->customer_id);
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('status')) {
            $this->audit->record(
                'order.status_changed',
                $order,
                $order->customer_id,
                AuditLogger::changesOf($order, ['status']),
            );
        }

        if ($order->wasChanged(['status', 'total_price', 'customer_id'])) {
            $this->refresh($order->customer_id);

            if ($order->wasChanged('customer_id')) {
                $this->refresh($order->getPrevious()['customer_id'] ?? null);
            }
        }
    }

    public function deleted(Order $order): void
    {
        $this->refresh($order->customer_id);
    }

    private function refresh(?int $customerId): void
    {
        if ($customerId) {
            $this->stats->recalculate($customerId);
        }
    }
}
