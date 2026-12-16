<?php

namespace App\Services\Checkout;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\Relationship;
use App\Models\Customer;
use App\Models\CustomerEvent;
use App\Models\EventType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\AuditActor;
use App\Services\AuditLogger;
use App\Services\Crm\ConsentService;
use App\Services\Crm\CustomerEventService;
use App\Services\Crm\CustomerResolver;
use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Facades\DB;

/**
 * Turns a validated checkout request into an order, inside one transaction:
 *
 *  1. lock the products, check they are on sale and in stock
 *  2. find or create the customer by normalised phone number
 *  3. create the order (subtotal + server-side delivery fee) and its lines,
 *     each line keeping the product name as it was at purchase
 *  4. if the customer described a recurring special day with day and month,
 *     record it as a customer event and link it to the order
 *  5. record the consents the customer ticked, with proof
 *
 * Customer statistics are recalculated by OrderObserver after commit.
 */
class PlaceOrder
{
    public function __construct(
        private readonly CustomerResolver $customers,
        private readonly CustomerEventService $events,
        private readonly ConsentService $consents,
        private readonly AuditLogger $audit,
        private readonly DeliveryFee $deliveryFee,
        private readonly FirstOrderDiscount $firstOrderDiscount,
    ) {
    }

    /**
     * @param array<string, mixed> $data validated StoreOrderRequest data
     * @throws OrderRejected
     */
    public function __invoke(array $data): Order
    {
        return DB::transaction(function () use ($data) {

            [$lines, $subtotal] = $this->lockAndPrice($data['items']);

            $phone = PhoneNumber::parse($data['customer_phone']);
            $customer = $this->customers->forCheckout($phone, $data['customer_name']);

            // Two orders from the same number at the same moment run one after
            // the other from here on, so the event de-duplication and consent
            // rows below (read, then write) cannot race each other.
            Customer::query()->whereKey($customer->getKey())->lockForUpdate()->first();

            $occasion = $data['occasion'] ?? [];
            $eventType = ! empty($occasion['event_type_id'])
                ? EventType::query()->active()->find($occasion['event_type_id'])
                : null;
            $relationship = $eventType && ! empty($occasion['relationship'])
                ? Relationship::tryFrom($occasion['relationship'])
                : null;

            /*
             | The welcome discount is decided here, on the server, from the
             | customer's own order history - never from anything the browser
             | sent. The delivery fee still looks at what the products cost,
             | so a discount cannot take the order under the free-delivery
             | threshold.
             */
            $discount = $this->firstOrderDiscount->forCheckout($customer, $subtotal);
            $fee = $this->deliveryFee->forSubtotal($subtotal);

            $order = Order::create([
                'customer_id' => $customer->getKey(),
                'occasion_event_type_id' => $eventType?->getKey(),
                'occasion_relationship' => $relationship?->value,
                'customer_name' => $data['customer_name'],
                'customer_phone' => $phone->e164(),
                'recipient_name' => $data['recipient_name'] ?? null,
                'recipient_phone' => $data['recipient_phone'] ?? null,
                'delivery_address' => $data['delivery_address'],
                'delivery_date' => $data['delivery_date'],
                'delivery_time' => $data['delivery_time'],
                'card_message' => $data['card_message'] ?? null,
                'subtotal' => $subtotal / 100,
                'discount_amount' => $discount / 100,
                'discount_percent' => $discount > 0 ? $this->firstOrderDiscount->percent() : null,
                'discount_reason' => $discount > 0 ? FirstOrderDiscount::REASON : null,
                'delivery_fee' => $fee / 100,
                'total_price' => ($subtotal - $discount + $fee) / 100,
                'status' => 'pending',
            ]);

            foreach ($lines as [$product, $quantity]) {
                OrderItem::create([
                    'order_id' => $order->getKey(),
                    'product_id' => $product->getKey(),
                    'product_name' => $product->name,
                    'quantity' => $quantity,
                    'price' => $product->price,
                ]);

                $product->decrement('stock', $quantity);
            }

            $this->customers->noteDifferentName($customer, $order);

            $consentInput = $data['consents'] ?? [];

            $event = $this->recordOccasion(
                $customer,
                $order,
                $eventType,
                $relationship,
                $occasion,
                ! empty($consentInput['event_reminders']),
            );

            $this->recordConsents($customer, $order, $consentInput, $event);

            $this->audit->record(
                'order.placed',
                $order,
                $customer,
                metadata: [
                    'total' => $order->total_price,
                    'items' => count($lines),
                    'discount' => $discount > 0 ? $order->discount_amount : null,
                    'customer_event_id' => $event?->getKey(),
                ],
                actor: AuditActor::customer($customer),
            );

            return $order;
        });
    }

    /**
     * @param list<array{id: int, qty: int}> $items
     * @return array{0: list<array{0: Product, 1: int}>, 1: int} lines and subtotal in qəpik
     */
    private function lockAndPrice(array $items): array
    {
        $products = Product::query()
            ->whereIn('id', array_unique(array_map(fn ($item) => (int) $item['id'], $items)))
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        // Quantities per product across all lines, so a product listed twice
        // cannot sell more than the stock.
        $wanted = [];
        foreach ($items as $item) {
            $wanted[(int) $item['id']] = ($wanted[(int) $item['id']] ?? 0) + (int) $item['qty'];
        }

        foreach ($wanted as $productId => $quantity) {
            $product = $products->get($productId);

            if (! $product || ! $product->is_active) {
                throw new OrderRejected(($product?->name ?? 'Məhsul') . ' satışda deyil.');
            }

            if ($product->stock < $quantity) {
                throw new OrderRejected("{$product->name} üçün kifayət qədər stok yoxdur.");
            }
        }

        $lines = [];
        $subtotal = 0;

        foreach ($items as $item) {
            $product = $products->get((int) $item['id']);
            $quantity = (int) $item['qty'];

            $lines[] = [$product, $quantity];
            $subtotal += (int) round(((float) $product->price) * 100) * $quantity;
        }

        return [$lines, $subtotal];
    }

    /**
     * Only a recurring occasion with a day and month becomes a customer
     * event; otherwise the order just keeps the occasion type/relationship.
     *
     * @param array<string, mixed> $occasion
     */
    private function recordOccasion(
        Customer $customer,
        Order $order,
        ?EventType $type,
        ?Relationship $relationship,
        array $occasion,
        bool $reminderConsent,
    ): ?CustomerEvent {
        if (! $type || empty($occasion['month']) || empty($occasion['day'])) {
            return null;
        }

        $recurring = array_key_exists('is_recurring', $occasion) && $occasion['is_recurring'] !== null
            ? (bool) $occasion['is_recurring']
            : $type->is_recurring_default;

        if (! $recurring) {
            return null;
        }

        $event = $this->events->fromCheckout(
            $customer,
            $order,
            $type,
            $relationship,
            $occasion['recipient_name'] ?? null,
            (int) $occasion['month'],
            (int) $occasion['day'],
            $reminderConsent,
        );

        $order->customer_event_id = $event->getKey();
        $order->saveQuietly();

        return $event;
    }

    /**
     * @param array<string, mixed> $consents
     */
    private function recordConsents(Customer $customer, Order $order, array $consents, ?CustomerEvent $event): void
    {
        $channel = Channel::from(config('crm.checkout_consent_channel', 'whatsapp'));

        $wanted = [
            // A reminder consent only makes sense for a day we now know about.
            ConsentPurpose::EventReminders->value => ! empty($consents['event_reminders']) && $event !== null,
            ConsentPurpose::Marketing->value => ! empty($consents['marketing']),
        ];

        foreach ($wanted as $purpose => $given) {
            if (! $given) {
                // An unticked box is not a withdrawal: nothing is recorded.
                continue;
            }

            $wording = config("crm.consent_wording.{$purpose}");

            $this->consents->grant(
                $customer,
                ConsentPurpose::from($purpose),
                $channel,
                ConsentSource::Checkout,
                $wording['text'] ?? null,
                $wording['version'] ?? null,
                $order,
                actor: AuditActor::customer($customer),
            );
        }
    }
}
