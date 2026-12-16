<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Services\Checkout\FirstOrderDiscount;
use App\Support\Phone\PhoneNumber;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The welcome discount: off until the owner switches it on, worked out by
 * the server from the phone number's own order history, and kept with the
 * order exactly as it was given.
 */
class FirstOrderDiscountTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-10-22 10:00:00', 'Asia/Baku'));
        $this->seed(ReferenceDataSeeder::class);

        $category = Category::create(['name' => 'Buketlər', 'slug' => 'buketler']);

        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Test buket',
            'slug' => 'test-buket',
            'price' => 100,
            'image' => 'products/none.webp',
            'stock' => 20,
            'is_active' => true,
        ]);
    }

    private function enable(int $percent = 15, ?float $minimum = null): void
    {
        Setting::put('first_order.enabled', true);
        Setting::put('first_order.percent', $percent);
        Setting::put('first_order.min_total', $minimum);
    }

    /** @param array<string, mixed> $overrides */
    private function order(array $overrides = [])
    {
        return $this->postJson('/api/orders', array_merge([
            'customer_name' => 'Aysel Məmmədova',
            'customer_phone' => '050 123 45 67',
            'delivery_address' => 'Bakı, Xaqani 41',
            'delivery_date' => '2026-10-23',
            'delivery_time' => '10:00 - 12:00',
            'items' => [['id' => $this->product->id, 'qty' => 2]],
        ], $overrides));
    }

    public function test_nothing_is_discounted_while_the_offer_is_switched_off(): void
    {
        $this->order()->assertOk();

        $order = Order::sole();
        $this->assertSame('0.00', $order->discount_amount);
        $this->assertNull($order->discount_percent);
        $this->assertSame('200.00', $order->total_price);

        $this->get('/')->assertOk()->assertDontSee('endirim');
    }

    public function test_the_first_order_of_a_new_number_is_discounted_and_the_second_is_not(): void
    {
        $this->enable(15);

        $this->order()->assertOk()->assertJsonPath('order.discount', 30);

        $first = Order::sole();
        $this->assertSame('30.00', $first->discount_amount);
        $this->assertSame(15, $first->discount_percent);
        $this->assertSame('first_order', $first->discount_reason);
        $this->assertSame('200.00', $first->subtotal);
        $this->assertSame('170.00', $first->total_price);
        $this->assertSame('İlk sifariş endirimi · 15%', $first->discountLabel());

        // The same number orders again: full price.
        $this->order()->assertOk();

        $second = Order::query()->latest('id')->first();
        $this->assertSame('0.00', $second->discount_amount);
        $this->assertSame('200.00', $second->total_price);

        // Another number is still a first order.
        $this->order(['customer_phone' => '055 765 43 21'])->assertOk();
        $this->assertSame('30.00', Order::query()->latest('id')->first()->discount_amount);
    }

    public function test_a_cancelled_order_does_not_use_up_the_discount(): void
    {
        $this->enable(10);

        $this->order()->assertOk();
        Order::query()->update(['status' => 'cancelled', 'discount_amount' => 0, 'discount_percent' => null, 'discount_reason' => null]);

        $this->order()->assertOk();

        $this->assertSame('20.00', Order::query()->latest('id')->first()->discount_amount);
    }

    public function test_the_minimum_order_is_respected(): void
    {
        $this->enable(15, 250);

        // 2 × 100 ₼ is under the minimum.
        $this->order()->assertOk();
        $this->assertSame('0.00', Order::sole()->discount_amount);

        $this->order(['customer_phone' => '055 765 43 21', 'items' => [['id' => $this->product->id, 'qty' => 3]]])->assertOk();
        $this->assertSame('45.00', Order::query()->latest('id')->first()->discount_amount);
    }

    public function test_the_delivery_fee_is_charged_on_what_the_products_cost(): void
    {
        $this->enable(50);
        Setting::put('delivery.fee', 10);
        Setting::put('delivery.free_threshold', 150);

        $this->order()->assertOk();

        $order = Order::sole();
        // 200 ₼ of products: delivery is free even though the discount is 100 ₼.
        $this->assertSame('100.00', $order->discount_amount);
        $this->assertSame('0.00', $order->delivery_fee);
        $this->assertSame('100.00', $order->total_price);
    }

    public function test_the_checkout_answers_whether_a_number_gets_the_discount(): void
    {
        $this->enable(15);

        $this->postJson('/api/first-order-discount', ['phone' => '050 123 45 67'])
            ->assertOk()
            ->assertJson(['eligible' => true, 'enabled' => true, 'percent' => 15]);

        $this->order()->assertOk();

        $this->postJson('/api/first-order-discount', ['phone' => '050 123 45 67'])
            ->assertOk()
            ->assertJson(['eligible' => false]);

        // Nothing else about the customer leaks out.
        $response = $this->postJson('/api/first-order-discount', ['phone' => '050 123 45 67'])->json();
        $this->assertSame(['eligible', 'enabled', 'percent', 'min_total'], array_keys($response));

        // A number that is not a number at all is simply not eligible.
        $this->postJson('/api/first-order-discount', ['phone' => 'salam'])->assertOk()->assertJson(['eligible' => false]);
    }

    public function test_the_answer_is_no_while_the_offer_is_off(): void
    {
        $this->postJson('/api/first-order-discount', ['phone' => '050 123 45 67'])
            ->assertOk()
            ->assertJson(['eligible' => false, 'enabled' => false]);
    }

    public function test_the_service_decides_on_the_customers_own_history(): void
    {
        $this->enable(20);
        $discount = app(FirstOrderDiscount::class);

        $customer = Customer::create(['phone_e164' => '+994501234567', 'full_name' => 'Aysel', 'source' => 'admin']);

        $this->assertTrue($discount->eligiblePhone(PhoneNumber::parse('050 123 45 67')));
        $this->assertSame(2000, $discount->forCheckout($customer, 10000));

        Order::create([
            'customer_id' => $customer->id,
            'customer_name' => 'Aysel',
            'customer_phone' => '+994501234567',
            'delivery_address' => 'Bakı',
            'delivery_date' => '2026-10-20',
            'delivery_time' => '10:00 - 12:00',
            'total_price' => 50,
            'status' => 'completed',
        ]);

        $this->assertFalse($discount->eligiblePhone(PhoneNumber::parse('050 123 45 67')));
        $this->assertSame(0, $discount->forCheckout($customer->fresh(), 10000));
    }

    public function test_the_storefront_shows_the_offer_only_when_it_is_on(): void
    {
        $this->get('/')->assertOk()->assertDontSee('İlk sifarişinizə');

        $this->enable(15);

        $this->get('/')
            ->assertOk()
            ->assertSee('İlk sifarişinizə')
            ->assertSee('15% endirim', false);

        $this->get('/cart')->assertOk()->assertSee('İlk sifariş endirimi');
    }

    public function test_only_an_administrator_can_change_the_offer_and_the_percent_is_checked(): void
    {
        $owner = \App\Models\Admin::create([
            'name' => 'Sahibkar',
            'email' => 'owner@example.test',
            'password' => \Illuminate\Support\Facades\Hash::make('correct-horse-2026'),
            'role' => \App\Enums\AdminRole::Owner,
        ]);

        $manager = \App\Models\Admin::create([
            'name' => 'Menecer',
            'email' => 'manager@example.test',
            'password' => \Illuminate\Support\Facades\Hash::make('correct-horse-2026'),
            'role' => \App\Enums\AdminRole::Manager,
        ]);

        $this->actingAs($manager, 'admin')->get('/admin/settings')->assertForbidden();

        $this->actingAs($owner, 'admin')
            ->from('/admin/settings')
            ->put('/admin/settings', ['first_order_enabled' => '1'])
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors('first_order_percent');

        $this->assertFalse((bool) Setting::get('first_order.enabled'));

        $this->actingAs($owner, 'admin')
            ->put('/admin/settings', ['first_order_enabled' => '1', 'first_order_percent' => 15, 'first_order_min_total' => 50])
            ->assertRedirect('/admin/settings');

        $this->assertTrue((bool) Setting::get('first_order.enabled'));
        $this->assertSame(15, Setting::get('first_order.percent'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated']);
    }
}
