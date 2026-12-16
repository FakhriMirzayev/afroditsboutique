<?php

namespace Tests\Feature\Crm;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** The existing admin pages still open after the CRM changes. */
class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_admin_page_renders_for_the_owner(): void
    {
        $owner = Admin::create([
            'name' => 'Sahib',
            'email' => 'owner@example.test',
            'password' => Hash::make('correct-horse-2026'),
            'role' => AdminRole::Owner,
        ]);

        $category = Category::create(['name' => 'Buketlər', 'slug' => 'buketler']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Ağ güllər',
            'slug' => 'ag-guller-1',
            'price' => 30,
            'image' => 'products/none.webp',
            'stock' => 5,
        ]);

        $order = Order::create([
            'customer_name' => 'Aysel',
            'customer_phone' => '+994501234567',
            'recipient_name' => null,
            'delivery_address' => 'Bakı',
            'delivery_date' => '2026-10-21',
            'delivery_time' => '12-15',
            'subtotal' => 30,
            'total_price' => 30,
            'status' => 'pending',
        ]);
        $order->items()->create(['product_id' => $product->id, 'product_name' => 'Ağ güllər', 'quantity' => 1, 'price' => 30]);

        // A deleted product must not break the order pages.
        $product->delete();

        $pages = [
            '/admin/dashboard',
            '/admin/orders',
            '/admin/orders?q=Aysel&status=pending',
            "/admin/orders/{$order->id}",
            '/admin/categories',
            '/admin/categories/create',
            "/admin/categories/{$category->id}/edit",
            '/admin/customers',
            '/admin/customers/create',
            '/admin/events',
            '/admin/settings',
        ];

        foreach ($pages as $page) {
            $this->actingAs($owner, 'admin')->get($page)->assertOk()->assertDontSee('Queen');
        }

        $this->actingAs($owner, 'admin')
            ->get("/admin/orders/{$order->id}")
            ->assertSee('Ağ güllər');

        // Products are edited on the dashboard.
        $this->actingAs($owner, 'admin')
            ->get('/admin/products')
            ->assertRedirect(route('admin.dashboard') . '#products');
    }
}
