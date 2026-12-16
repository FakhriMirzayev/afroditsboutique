<?php

namespace App\Services\Crm;

use App\Enums\RecordSource;
use App\Models\Customer;
use App\Models\Order;
use App\Services\AuditActor;
use App\Services\AuditLogger;
use App\Support\Phone\PhoneNumber;

/**
 * Finds or creates the customer behind an order. The normalised phone number
 * is the only identity key: a different name, email or address never merges
 * or splits customers.
 */
class CustomerResolver
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * Call inside the order transaction. The unique index on phone_e164 plus
     * createOrFirst() means two simultaneous orders from one number can never
     * create two customers.
     */
    public function forCheckout(PhoneNumber $phone, string $name): Customer
    {
        $name = mb_substr(trim($name), 0, 200);

        $customer = Customer::createOrFirst(
            ['phone_e164' => $phone->e164()],
            ['full_name' => $name, 'source' => RecordSource::Checkout->value]
        );

        if ($customer->wasRecentlyCreated) {
            $this->audit->record(
                'customer.created',
                $customer,
                $customer,
                metadata: ['source' => RecordSource::Checkout->value],
                actor: AuditActor::customer($customer),
            );
        }

        return $customer;
    }

    /**
     * The profile name is never overwritten by an order. When an order uses a
     * different name, keep a trace of it so an admin can decide.
     */
    public function noteDifferentName(Customer $customer, Order $order): void
    {
        if ($customer->wasRecentlyCreated) {
            return;
        }

        $normalise = fn (?string $value) => mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $value)));

        if ($normalise($customer->full_name) === $normalise($order->customer_name)) {
            return;
        }

        $this->audit->record(
            'customer.order_name_differs',
            $order,
            $customer,
            metadata: ['profile_name' => $customer->full_name, 'order_name' => $order->customer_name],
            actor: AuditActor::customer($customer),
        );
    }
}
