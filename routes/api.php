<?php

use App\Http\Controllers\Api\DiscountController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

/*
 | Checkout. The storefront pages are server-rendered (routes/web.php), so
 | placing an order is the only public API call.
 |
 | At most 10 orders per minute from one IP, so a script cannot flood the
 | shop with fake orders or drain stock.
 */
Route::post('/orders', [OrderController::class, 'store'])
    ->middleware('throttle:10,1,api-orders');

/*
 | Whether the welcome discount applies to the number typed at checkout.
 | The number travels in the body, the answer is a yes/no plus the public
 | percentage, and the limit keeps anyone from trying numbers in bulk.
 */
Route::post('/first-order-discount', [DiscountController::class, 'firstOrder'])
    ->middleware('throttle:20,1,api-discount');

/*
 | WhatsApp Cloud API webhook (Meta). GET is the subscription check with the
 | verify token; every POST must carry a valid X-Hub-Signature-256. The
 | limits are generous: Meta sends a status for every message.
 */
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])
    ->middleware('throttle:60,1,whatsapp-verify');

Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])
    ->middleware('throttle:1200,1,whatsapp-webhook');
