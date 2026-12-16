<?php

namespace Tests\Feature\Crm;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\ConsentEvent;
use App\Models\Customer;
use App\Models\CustomerConsent;
use App\Models\CustomerEvent;
use App\Models\EventType;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Checkout -> customer, event and consent. All records here live only in
 * the in-memory test database for the duration of one test.
 */
class CheckoutCrmTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        // 20 October 2026, 10:00 in Baku.
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Asia/Baku'));

        $this->seed(ReferenceDataSeeder::class);

        $category = Category::create(['name' => 'Buketlər', 'slug' => 'buketler']);

        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Ağ güllər',
            'slug' => 'ag-guller-1',
            'price' => 25.50,
            'image' => 'products/test.webp',
            'stock' => 10,
            'is_active' => true,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'customer_name' => 'Fikrət Məmmədov',
            'customer_phone' => '+994501234567',
            'recipient_name' => 'Səbinə',
            'recipient_phone' => '',
            'delivery_address' => 'Bakı, Nizami küçəsi 10',
            'delivery_date' => '2026-10-21',
            'delivery_time' => '12-15',
            'card_message' => "Ad günün mübarək!\nSevgilərlə",
            'items' => [['id' => $this->product->id, 'qty' => 1]],
        ], $overrides);
    }

    private function birthday(): EventType
    {
        return EventType::where('key', 'birthday')->firstOrFail();
    }

    public function test_the_existing_checkout_payload_still_works_and_creates_a_customer(): void
    {
        $response = $this->postJson('/api/orders', $this->payload(['customer_phone' => '050 123 45 67']))
            ->assertOk()
            ->assertJson(['success' => true, 'order' => ['status' => 'pending', 'items' => 1]]);

        $order = Order::findOrFail($response->json('order.id'));
        $customer = Customer::sole();

        $this->assertSame('+994501234567', $customer->phone_e164);
        $this->assertSame('Fikrət Məmmədov', $customer->full_name);
        $this->assertSame('checkout', $customer->source->value);
        $this->assertSame($customer->id, $order->customer_id);
        $this->assertSame('+994501234567', $order->customer_phone);
        $this->assertSame('25.50', $order->subtotal);
        $this->assertSame('0.00', $order->delivery_fee);
        $this->assertSame('25.50', $order->total_price);
        $this->assertNull($order->customer_event_id);

        $this->assertSame('Ağ güllər', $order->items()->first()->product_name);
        $this->assertSame(9, $this->product->fresh()->stock);

        $customer->refresh();
        $this->assertSame(1, $customer->orders_count);
        $this->assertSame('0.00', $customer->total_spent);

        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.created', 'customer_id' => $customer->id, 'actor_type' => 'customer']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.placed', 'subject_id' => $order->id, 'subject_type' => 'order']);
        $this->assertSame(0, CustomerEvent::count());
        $this->assertSame(0, CustomerConsent::count());
    }

    public function test_the_same_number_in_different_formats_is_one_customer(): void
    {
        foreach (['0501234567', '+994 (50) 123-45-67', '994501234567'] as $phone) {
            $this->postJson('/api/orders', $this->payload(['customer_phone' => $phone]))->assertOk();
        }

        $this->assertSame(1, Customer::count());
        $this->assertSame(3, Customer::sole()->orders_count);
        $this->assertSame(3, Order::where('customer_id', Customer::sole()->id)->count());
    }

    public function test_an_existing_profile_is_reused_and_its_name_is_not_overwritten(): void
    {
        $existing = Customer::create([
            'phone_e164' => '+994501234567',
            'full_name' => 'Fikrət M.',
            'source' => 'admin',
        ]);

        $this->postJson('/api/orders', $this->payload())->assertOk();

        $this->assertSame(1, Customer::count());
        $this->assertSame('Fikrət M.', $existing->fresh()->full_name);
        $this->assertSame('Fikrət Məmmədov', Order::sole()->customer_name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.order_name_differs', 'customer_id' => $existing->id]);
    }

    public function test_invalid_phone_numbers_are_rejected(): void
    {
        foreach (['0121234567', '+79161234567', '+99450123456'] as $phone) {
            $this->postJson('/api/orders', $this->payload(['customer_phone' => $phone]))
                ->assertStatus(422)
                ->assertJsonValidationErrors(['customer_phone' => 'Telefon nömrəsi düzgün formatda deyil.']);
        }

        $this->assertSame(0, Customer::count());
    }

    public function test_an_occasion_without_a_date_is_kept_on_the_order_only(): void
    {
        $this->postJson('/api/orders', $this->payload([
            'occasion' => ['event_type_id' => $this->birthday()->id, 'relationship' => 'mother'],
            'consents' => ['event_reminders' => true],
        ]))->assertOk();

        $order = Order::sole();

        $this->assertSame($this->birthday()->id, $order->occasion_event_type_id);
        $this->assertSame('mother', $order->occasion_relationship);
        $this->assertNull($order->customer_event_id);
        $this->assertSame(0, CustomerEvent::count());
        // A reminder consent needs a known date.
        $this->assertSame(0, CustomerConsent::count());
    }

    public function test_a_dated_occasion_creates_the_event_from_the_customers_own_date(): void
    {
        $this->postJson('/api/orders', $this->payload([
            'occasion' => [
                'event_type_id' => $this->birthday()->id,
                'recipient_name' => 'Səbinə',
                'relationship' => 'mother',
                'month' => 10,
                'day' => 25,
                'is_recurring' => true,
            ],
            'consents' => ['event_reminders' => true, 'marketing' => false],
        ]))->assertOk();

        $order = Order::sole();
        $event = CustomerEvent::sole();

        // The date the customer gave - not the order date (20 Oct) or delivery date (21 Oct).
        $this->assertSame(10, $event->event_month);
        $this->assertSame(25, $event->event_day);
        $this->assertNull($event->event_year);
        $this->assertSame('2026-10-25', $event->next_occurrence_on);
        $this->assertSame(5, $event->days_remaining);
        $this->assertTrue($event->is_recurring);
        $this->assertTrue($event->reminder_enabled);
        $this->assertFalse($event->marketing_enabled);
        $this->assertSame('checkout', $event->source->value);
        $this->assertSame('mother', $event->relationship->value);
        $this->assertSame($order->id, $event->source_order_id);
        $this->assertSame($event->id, $order->customer_event_id);

        $consent = CustomerConsent::sole();
        $this->assertSame('event_reminders', $consent->purpose->value);
        $this->assertSame('whatsapp', $consent->channel->value);
        $this->assertTrue($consent->isGranted());

        $proof = ConsentEvent::sole();
        $this->assertSame('granted', $proof->action->value);
        $this->assertSame('checkout', $proof->source->value);
        $this->assertSame(config('crm.consent_wording.event_reminders.text'), $proof->wording);
        $this->assertSame(config('crm.consent_wording.event_reminders.version'), $proof->wording_version);
        $this->assertSame($order->id, $proof->order_id);
        $this->assertSame('127.0.0.1', $proof->ip_address);

        $this->assertDatabaseHas('audit_logs', ['action' => 'event.created', 'subject_id' => $event->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'consent.granted', 'customer_id' => $order->customer_id]);
    }

    public function test_without_the_reminder_box_the_event_is_saved_but_silent(): void
    {
        $this->postJson('/api/orders', $this->payload([
            'occasion' => ['event_type_id' => $this->birthday()->id, 'month' => 3, 'day' => 8],
        ]))->assertOk();

        $this->assertFalse(CustomerEvent::sole()->reminder_enabled);
        $this->assertSame(0, CustomerConsent::count());
        $this->assertSame(0, ConsentEvent::count());
    }

    public function test_reminder_and_marketing_consents_are_independent(): void
    {
        $this->postJson('/api/orders', $this->payload([
            'consents' => ['marketing' => true],
        ]))->assertOk();

        $customer = Customer::sole();

        $this->assertTrue($customer->hasConsent(\App\Enums\ConsentPurpose::Marketing, \App\Enums\Channel::WhatsApp));
        $this->assertFalse($customer->hasConsent(\App\Enums\ConsentPurpose::EventReminders, \App\Enums\Channel::WhatsApp));
        $this->assertSame(config('crm.consent_wording.marketing.text'), ConsentEvent::sole()->wording);
    }

    public function test_the_same_occasion_twice_reuses_one_event(): void
    {
        $occasion = ['event_type_id' => $this->birthday()->id, 'relationship' => 'mother', 'month' => 10, 'day' => 25];

        $this->postJson('/api/orders', $this->payload(['occasion' => $occasion]))->assertOk();
        $this->assertFalse(CustomerEvent::sole()->reminder_enabled);

        $this->postJson('/api/orders', $this->payload([
            'occasion' => $occasion,
            'consents' => ['event_reminders' => true],
        ]))->assertOk();

        $event = CustomerEvent::sole();
        $this->assertTrue($event->reminder_enabled);
        $this->assertSame(2, Order::where('customer_event_id', $event->id)->count());
    }

    public function test_a_one_off_occasion_is_not_stored_as_an_event(): void
    {
        $other = EventType::where('key', 'other')->firstOrFail();

        $this->postJson('/api/orders', $this->payload([
            'occasion' => ['event_type_id' => $other->id, 'month' => 11, 'day' => 2],
        ]))->assertOk();

        $this->assertSame(0, CustomerEvent::count());
        $this->assertSame($other->id, Order::sole()->occasion_event_type_id);
    }

    public function test_impossible_dates_and_inactive_types_are_rejected(): void
    {
        $this->postJson('/api/orders', $this->payload([
            'occasion' => ['event_type_id' => $this->birthday()->id, 'month' => 2, 'day' => 30],
        ]))->assertStatus(422)->assertJsonValidationErrors(['occasion.day']);

        $this->postJson('/api/orders', $this->payload([
            'occasion' => ['event_type_id' => $this->birthday()->id, 'month' => 2, 'day' => 29],
        ]))->assertOk();
        $this->assertSame('2027-02-28', CustomerEvent::sole()->next_occurrence_on);

        $this->birthday()->update(['is_active' => false]);

        $this->postJson('/api/orders', $this->payload([
            'occasion' => ['event_type_id' => $this->birthday()->id, 'month' => 5, 'day' => 1],
        ]))->assertStatus(422)->assertJsonValidationErrors(['occasion.event_type_id']);

        $this->postJson('/api/orders', $this->payload([
            'occasion' => ['month' => 5, 'day' => 1],
        ]))->assertStatus(422)->assertJsonValidationErrors(['occasion.event_type_id']);
    }

    public function test_deleted_products_and_stock_are_checked(): void
    {
        $this->postJson('/api/orders', $this->payload([
            'items' => [['id' => $this->product->id, 'qty' => 6], ['id' => $this->product->id, 'qty' => 6]],
        ]))->assertStatus(422)->assertJson(['success' => false, 'message' => 'Ağ güllər üçün kifayət qədər stok yoxdur.']);

        $this->assertSame(10, $this->product->fresh()->stock);
        $this->assertSame(0, Order::count());
        $this->assertSame(0, Customer::count());

        $this->product->delete();

        $this->postJson('/api/orders', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.id']);
    }

    public function test_the_delivery_fee_comes_from_the_shop_settings(): void
    {
        Setting::put('delivery.fee', 10);
        Setting::put('delivery.free_threshold', 50);

        $this->postJson('/api/orders', $this->payload())->assertOk();
        $this->postJson('/api/orders', $this->payload(['items' => [['id' => $this->product->id, 'qty' => 2]]]))->assertOk();

        [$small, $large] = Order::orderBy('id')->get();

        $this->assertSame(['25.50', '10.00', '35.50'], [$small->subtotal, $small->delivery_fee, $small->total_price]);
        $this->assertSame(['51.00', '0.00', '51.00'], [$large->subtotal, $large->delivery_fee, $large->total_price]);
    }

    public function test_an_empty_recipient_name_no_longer_breaks_the_order(): void
    {
        $this->postJson('/api/orders', $this->payload(['recipient_name' => '']))->assertOk();

        $this->assertNull(Order::sole()->recipient_name);
    }
}
