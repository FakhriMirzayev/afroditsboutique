<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\AuditLogger;
use App\Support\BusinessClock;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';
        $status = is_string($request->query('status')) && array_key_exists($request->query('status'), Order::STATUSES)
            ? $request->query('status')
            : '';

        $orders = Order::query()
            ->with('customer')
            ->withCount('items')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $digits = preg_replace('/\D+/', '', $search);
                $number = ltrim($search, '#№ ');

                $query->where(function ($query) use ($search, $digits, $number) {
                    $query->where('customer_name', 'like', '%' . addcslashes($search, '%_\\') . '%')
                        ->orWhere('recipient_name', 'like', '%' . addcslashes($search, '%_\\') . '%');

                    if (strlen($digits) >= 4) {
                        $query->orWhere('customer_phone', 'like', '%' . $digits . '%');
                    }

                    if (ctype_digit($number)) {
                        $query->orWhere('id', (int) $number);
                    }
                });
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        [$todayStart, $todayEnd] = $this->businessToday();

        return view('admin.orders.index', [
            'orders' => $orders,
            'search' => $search,
            'status' => $status,
            'totalOrders' => Order::count(),
            'pendingOrders' => Order::where('status', 'pending')->count(),
            'completedOrders' => Order::where('status', 'completed')->count(),
            'todayRevenue' => Order::whereBetween('created_at', [$todayStart, $todayEnd])
                ->where('status', '!=', 'cancelled')
                ->sum('total_price'),
        ]);
    }

    public function show(Order $order)
    {
        $order->load(['items.product', 'customer', 'customerEvent', 'occasionEventType']);

        return view('admin.orders.show', compact('order'));
    }

    public function update(Request $request, Order $order)
    {
        $request->validate([
            'status' => ['required', Rule::in(array_keys(Order::STATUSES))],
        ], [
            'status.required' => 'Statusu seçin.',
            'status.in' => 'Belə status yoxdur.',
        ]);

        $order->update([
            'status' => $request->status
        ]);

        return back()->with('success', 'Status yeniləndi.');
    }

    public function destroy(Order $order, AuditLogger $audit)
    {
        $audit->record('order.deleted', null, $order->customer_id, metadata: [
            'order_id' => $order->getKey(),
            'total' => $order->total_price,
            'status' => $order->status,
            'customer_name' => $order->customer_name,
        ]);

        $order->items()->delete();
        $order->delete();

        return redirect()
            ->route('admin.orders.index')
            ->with('success', 'Sifariş silindi.');
    }

    public function stats()
    {
        [$todayStart, $todayEnd] = $this->businessToday();

        return response()->json([
            'totalOrders' => Order::count(),
            'pendingOrders' => Order::where('status', 'pending')->count(),
            'completedOrders' => Order::where('status', 'completed')->count(),
            'todayRevenue' => number_format(
                Order::whereBetween('created_at', [$todayStart, $todayEnd])->where('status', '!=', 'cancelled')->sum('total_price'),
                2
            ),
        ]);
    }

    public function changeStatus(Request $request, Order $order)
    {
        $request->validate([
            'status' => ['required', Rule::in(array_keys(Order::STATUSES))],
        ], [
            'status.required' => 'Statusu seçin.',
            'status.in' => 'Belə status yoxdur.',
        ]);

        $order->update([
            'status' => $request->status
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Status yeniləndi.',
                'order' => $order,
            ]);
        }

        return redirect()
            ->route('admin.orders.index')
            ->with('success', 'Status yeniləndi.');
    }

    /** Start and end of today in the shop's time zone, as UTC instants. */
    private function businessToday(): array
    {
        $today = BusinessClock::today();

        return [$today->utc(), $today->addDay()->utc()];
    }
}
