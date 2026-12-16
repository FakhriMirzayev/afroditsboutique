<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CustomerStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CustomerEvent;
use App\Models\Order;
use App\Models\Product;
use App\Support\Messaging\MessagingOverview;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, MessagingOverview $messaging)
    {
        $admin = $request->user('admin');

        $products = Product::with('category')->latest()->get();

        // The board needs open orders and recent history; older orders are on
        // the paginated "Bütün sifarişlər" page.
        $orders = $admin->can('view_orders')
            ? Order::with('items.product')
                ->where(fn ($query) => $query
                    ->whereNotIn('status', ['completed', 'cancelled'])
                    ->orWhere('created_at', '>=', now()->subDays(60)))
                ->latest()
                ->limit(500)
                ->get()
            : collect();

        $categories = Category::withCount('products')->orderBy('name')->get();

        $upcomingEvents = $admin->can('view_customers')
            ? CustomerEvent::query()
                ->upcomingWithin(7)
                ->whereHas('customer', fn ($query) => $query->where('status', '!=', CustomerStatus::Anonymized->value))
                ->with(['customer', 'eventType'])
                ->orderBy('next_occurrence_on')
                ->limit(6)
                ->get()
            : collect();

        return view('admin.dashboard', [
            'products' => $products,
            'orders' => $orders,
            'categories' => $categories,
            'latestProducts' => Product::latest()->take(5)->get(),
            'lowStockProducts' => Product::where('is_active', true)->where('stock', '<=', 5)->orderBy('stock')->take(5)->get(),
            'upcomingEvents' => $upcomingEvents,
            'totalOrders' => $admin->can('view_orders') ? Order::count() : 0,
            'messaging' => $messaging->for($admin),
        ]);
    }
}
