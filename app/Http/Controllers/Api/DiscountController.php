<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Checkout\FirstOrderDiscount;
use App\Support\Phone\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/**
 * Tells the checkout page whether the welcome discount applies to the phone
 * number the visitor typed, so the basket can show the real total before
 * the order is sent.
 *
 * The answer is a yes/no and the percentage - no name, no order history,
 * nothing else about the customer. The server works the discount out again
 * when the order is placed, so this answer only ever affects what is shown.
 * The number is sent in the body (never in the address) and the route is
 * rate limited.
 */
class DiscountController extends Controller
{
    public function firstOrder(Request $request, FirstOrderDiscount $discount): JsonResponse
    {
        $terms = $discount->publicTerms();

        if (! $terms['enabled']) {
            return response()->json(['eligible' => false] + $terms);
        }

        $phone = PhoneNumber::tryParse(is_string($request->input('phone')) ? $request->input('phone') : null);

        return response()->json([
            'eligible' => $phone !== null && $discount->eligiblePhone($phone),
        ] + $terms);
    }
}
