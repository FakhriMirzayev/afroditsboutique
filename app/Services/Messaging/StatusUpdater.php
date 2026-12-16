<?php

namespace App\Services\Messaging;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\MessageStatus;
use App\Enums\SendFailure;
use App\Models\Message;
use App\Models\MessageStatusEvent;
use App\Services\AuditActor;
use App\Services\Campaigns\CampaignControl;
use App\Services\Crm\ConsentService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Applies a status Meta reported in the webhook ("sent", "delivered",
 * "read", "failed") to the message with that wamid. Every report is kept in
 * message_status_events; the message's own status only moves forward, so a
 * late "delivered" never turns a "read" message back.
 */
final class StatusUpdater
{
    public function __construct(
        private readonly ErrorClassifier $classifier,
        private readonly ConsentService $consents,
        private readonly CampaignControl $campaigns,
        private readonly TemplateSync $templates,
        private readonly IntegrationGuard $guard,
    ) {
    }

    /**
     * @param array<string, mixed> $status one entry of value.statuses
     * @return bool false when no message has this wamid (yet)
     */
    public function apply(array $status): bool
    {
        $wamid = is_string($status['id'] ?? null) ? $status['id'] : null;
        $reported = strtolower((string) ($status['status'] ?? ''));

        if ($wamid === null || $reported === '') {
            return true;
        }

        $message = Message::query()->with(['customer', 'campaignRun', 'template'])->where('provider_message_id', $wamid)->first();

        if (! $message) {
            return false;
        }

        $error = is_array($status['errors'][0] ?? null) ? $status['errors'][0] : null;
        $code = isset($error['code']) && is_numeric($error['code']) ? (int) $error['code'] : null;
        $at = isset($status['timestamp']) && is_numeric($status['timestamp'])
            ? CarbonImmutable::createFromTimestamp((int) $status['timestamp'])
            : CarbonImmutable::now();

        MessageStatusEvent::create([
            'message_id' => $message->getKey(),
            'status' => mb_substr($reported, 0, 20),
            'error_code' => $code !== null ? (string) $code : null,
            'occurred_at' => $at,
            'payload' => $status,
        ]);

        match ($reported) {
            'sent' => $this->forward($message, MessageStatus::Sent, ['sent_at' => $message->sent_at ?? $at]),
            'delivered' => $this->forward($message, MessageStatus::Delivered, ['delivered_at' => $message->delivered_at ?? $at]),
            'read' => $this->forward($message, MessageStatus::Read, [
                'read_at' => $message->read_at ?? $at,
                'delivered_at' => $message->delivered_at ?? $at,
            ]),
            'failed' => $this->failed($message, $code, $error, $at),
            default => null,
        };

        return true;
    }

    /** @param array<string, mixed> $timestamps */
    private function forward(Message $message, MessageStatus $status, array $timestamps): void
    {
        $fields = $timestamps;

        // Only along the main path, and only forward.
        if ($message->status->reachedMeta() && $status->rank() > $message->status->rank()) {
            $fields['status'] = $status;
        }

        $message->forceFill($fields)->save();
    }

    /** @param array<string, mixed>|null $error */
    private function failed(Message $message, ?int $code, ?array $error, CarbonImmutable $at): void
    {
        // A failure reported after delivery does not undo the delivery.
        if (! in_array($message->status, [MessageStatus::Sending, MessageStatus::Sent, MessageStatus::Unknown], true)) {
            return;
        }

        $failure = $code !== null ? $this->classifier->classify($code) : SendFailure::Permanent;
        $text = trim(implode(': ', array_filter([
            is_string($error['title'] ?? null) ? $error['title'] : (is_string($error['message'] ?? null) ? $error['message'] : null),
            is_string($error['error_data']['details'] ?? null) ? $error['error_data']['details'] : null,
        ])));

        $message->forceFill([
            'status' => MessageStatus::Failed,
            'failed_at' => $at,
            'error_code' => $code !== null ? (string) $code : null,
            'error_group' => $failure,
            'error_message' => $text !== '' ? mb_substr($text, 0, 500) : null,
        ])->save();

        if ($failure === SendFailure::OptedOut && $message->customer && $message->purpose === ConsentPurpose::Marketing) {
            DB::transaction(fn () => $this->consents->revoke(
                $message->customer,
                ConsentPurpose::Marketing,
                Channel::WhatsApp,
                ConsentSource::WhatsAppPreferences,
                'WhatsApp: alıcı marketinq mesajlarını dayandırıb (Meta xətası 131050).',
                null,
                AuditActor::provider(),
            ));
        }

        if ($failure === SendFailure::Template) {
            if ($message->template && $code !== null) {
                $this->templates->applyErrorCode($message->template, $code);
            }

            if ($message->campaignRun) {
                $this->campaigns->pauseRun($message->campaignRun, 'template', $text !== '' ? $code . ' — ' . $text : null);
            }
        }

        if ($failure === SendFailure::Account) {
            $this->guard->suspend(($code !== null ? $code . ' — ' : '') . ($text !== '' ? $text : 'Meta hesab xətası'));
        }

        if ($message->campaignRun) {
            $this->campaigns->completeIfDone($message->campaignRun);
        }
    }
}
