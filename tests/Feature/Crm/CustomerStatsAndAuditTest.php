<?php

namespace Tests\Feature\Crm;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\ConsentEvent;
use App\Models\Customer;
use App\Models\Order;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class CustomerStatsAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): Customer
    {
        return Customer::create(['phone_e164' => '+994551112233', 'full_name' => 'Leyla', 'source' => 'admin']);
    }

    private function order(Customer $customer, string $status, float $total): Order
    {
        return Order::create([
            'customer_id' => $customer->id,
            'customer_name' => $customer->full_name,
            'customer_phone' => $customer->phone_e164,
            'delivery_address' => 'Bakı',
            'delivery_date' => '2026-10-21',
            'delivery_time' => '12-15',
            'subtotal' => $total,
            'total_price' => $total,
            'status' => $status,
        ]);
    }

    public function test_spent_counts_only_completed_orders_and_cancelled_ones_are_ignored(): void
    {
        $customer = $this->customer();

        $this->order($customer, 'completed', 40);
        $this->order($customer, 'completed', 60);
        $this->order($customer, 'pending', 30);
        $this->order($customer, 'cancelled', 999);

        $customer->refresh();

        $this->assertSame(3, $customer->orders_count);
        $this->assertSame(2, $customer->completed_orders_count);
        $this->assertSame('100.00', $customer->total_spent);
        $this->assertNotNull($customer->first_order_at);
        $this->assertNotNull($customer->last_order_at);
    }

    public function test_a_status_change_updates_the_stats_and_is_audited(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer, 'delivering', 50);

        $admin = Admin::create([
            'name' => 'Operator',
            'email' => 'op@example.test',
            'password' => Hash::make('correct-horse-2026'),
            'role' => AdminRole::Receptionist,
        ]);

        $this->actingAs($admin, 'admin')
            ->patchJson("/admin/orders/{$order->id}/status", ['status' => 'completed'])
            ->assertOk();

        $customer->refresh();
        $this->assertSame(1, $customer->completed_orders_count);
        $this->assertSame('50.00', $customer->total_spent);

        $log = AuditLog::where('action', 'order.status_changed')->sole();
        $this->assertSame('admin', $log->actor_type->value);
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame($customer->id, $log->customer_id);
        $this->assertSame(['status' => ['from' => 'delivering', 'to' => 'completed']], $log->changes);
    }

    public function test_the_nightly_recalculation_repairs_drifted_numbers(): void
    {
        $customer = $this->customer();
        $this->order($customer, 'completed', 25);

        Customer::whereKey($customer->id)->update(['orders_count' => 99, 'total_spent' => 1]);

        $this->artisan('crm:recalculate-customer-stats')->assertSuccessful();

        $customer->refresh();
        $this->assertSame(1, $customer->orders_count);
        $this->assertSame('25.00', $customer->total_spent);
    }

    public function test_audit_entries_and_consent_proof_cannot_be_changed(): void
    {
        $customer = $this->customer();
        $log = app(AuditLogger::class)->record('note.added', $customer, $customer);

        $this->assertSame('system', $log->actor_type->value);

        try {
            $log->update(['action' => 'something.else']);
            $this->fail('An audit entry was changed.');
        } catch (LogicException) {
        }

        try {
            $log->delete();
            $this->fail('An audit entry was deleted.');
        } catch (LogicException) {
        }

        $proof = ConsentEvent::create([
            'customer_id' => $customer->id,
            'purpose' => 'marketing',
            'channel' => 'whatsapp',
            'action' => 'granted',
            'source' => 'admin',
        ]);

        $this->expectException(LogicException::class);
        $proof->update(['action' => 'revoked']);
    }

    public function test_a_deleted_product_keeps_its_order_lines(): void
    {
        $category = \App\Models\Category::create(['name' => 'Qutular', 'slug' => 'qutular']);
        $product = \App\Models\Product::create([
            'category_id' => $category->id,
            'name' => 'Qırmızı qutu',
            'slug' => 'qirmizi-qutu-1',
            'price' => 80,
            'image' => 'products/x.webp',
        ]);

        $order = $this->order($this->customer(), 'completed', 80);
        $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 1, 'price' => 80]);

        $product->delete();

        $this->assertSoftDeleted($product);
        $line = $order->items()->first();
        $this->assertSame('Qırmızı qutu', $line->display_name);
        $this->assertSame($product->id, $line->product_id);
        $this->assertSame(0, \App\Models\Product::count());
    }
}
