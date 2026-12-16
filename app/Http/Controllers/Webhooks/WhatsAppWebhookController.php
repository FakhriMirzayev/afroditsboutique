<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppSettings;
use App\Models\WhatsAppWebhookCall;
use App\Services\Messaging\WebhookProcessor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * Meta's WhatsApp webhook: GET is the subscription check (verify token),
 * POST carries message statuses, incoming messages, marketing preference
 * changes and template review results.
 *
 * Every POST is checked against the X-Hub-Signature-256 header (HMAC-SHA256
 * of the raw body with the App Secret); without a valid signature nothing
 * is processed. Every request is logged for 30 days.
 */
class WhatsAppWebhookController extends Controller
{
    private const MAX_STORED_BYTES = 1_000_000;

    public function verify(Request $request): Response
    {
        $token = WhatsAppSettings::current()->secret('verify_token');
        $given = $request->query('hub_verify_token');

        if ($request->query('hub_mode') === 'subscribe' && $token !== null && is_string($given) && hash_equals($token, $given)) {
            return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return response('Forbidden', 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function receive(Request $request, WebhookProcessor $processor)
    {
        $raw = $request->getContent();
        $secret = WhatsAppSettings::current()->secret('app_secret');
        $signature = (string) $request->header('X-Hub-Signature-256', '');
        $valid = $secret !== null
            && str_starts_with($signature, 'sha256=')
            && hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $signature);

        $call = WhatsAppWebhookCall::create([
            'signature_valid' => $valid,
            'payload' => strlen($raw) > self::MAX_STORED_BYTES ? substr($raw, 0, self::MAX_STORED_BYTES) : $raw,
        ]);

        if (! $valid) {
            $call->forceFill(['processed_at' => now(), 'error' => $secret === null ? 'App Secret daxil edilməyib' : 'İmza yanlışdır'])->save();

            return response()->json(['error' => 'invalid signature'], 403);
        }

        $payload = json_decode($raw, true);

        if (! is_array($payload)) {
            $call->forceFill(['processed_at' => now(), 'error' => 'JSON deyil'])->save();

            return response()->json(['error' => 'invalid payload'], 400);
        }

        try {
            $result = $processor->process($payload);

            $call->forceFill([
                'processed_at' => now(),
                'attempts' => 1,
                'needs_retry' => $result['unmatched'] > 0,
                'error' => $result['unmatched'] > 0 ? 'Tapılmayan mesaj statusu: ' . $result['unmatched'] : null,
            ])->save();
        } catch (Throwable $e) {
            report($e);

            // Kept for a retry; Meta gets 200 so it does not resend forever.
            $call->forceFill(['attempts' => 1, 'needs_retry' => true, 'error' => mb_substr($e->getMessage(), 0, 500)])->save();
        }

        return response()->json(['ok' => true]);
    }
}
