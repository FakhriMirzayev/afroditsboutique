<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Services\Checkout\OrderRejected;
use App\Services\Checkout\PlaceOrder;

class OrderController extends Controller
{
    public function store(StoreOrderRequest $request, PlaceOrder $placeOrder)
    {
        try {
            $order = $placeOrder($request->validated());
        } catch (OrderRejected $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Sifariş uğurla qəbul edildi.',
            'order' => [
                'id' => $order->id,
                'status' => $order->status,
                'subtotal' => (float) $order->subtotal,
                'discount' => (float) $order->discount_amount,
                'discount_label' => $order->discountLabel(),
                'delivery_fee' => (float) $order->delivery_fee,
                'total' => $order->total_price,
                'items' => $order->items()->count(),
            ],
        ]);
    }
}
