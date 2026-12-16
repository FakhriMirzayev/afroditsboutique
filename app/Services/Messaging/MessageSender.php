<?php

namespace App\Services\Messaging;

use App\Enums\CampaignRunStatus;
use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\MessageStatus;
use App\Enums\SendFailure;
use App\Models\Message;
use App\Models\ReminderRule;
use App\Models\WhatsAppSettings;
use App\Services\AuditActor;
use App\Services\Campaigns\CampaignControl;
use App\Services\Crm\ConsentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Sends one queued message (called by the SendMessage job).
 *
 * Right before sending everything is checked again: the message is still
 * queued and before its deadline, its campaign run is still sending, the
 * integration is on, and - for real customers - the consent is still in
 * force. The message is then moved from "queued" to "sending" with a single
 * conditional UPDATE, so two workers can never send it twice. Meta's real
 * answer decides the outcome; nothing is recorded as sent unless Meta
 * accepted it and returned its wamid.
 */
final class MessageSender
{
    public const RATE_LIMIT_KEY = 'whatsapp-send';

    public function __construct(
        private readonly Gateway $gateway,
        private readonly SendPolicy $policy,
        private readonly ConsentService $consents,
        private readonly IntegrationGuard $guard,
        private readonly CampaignControl $campaigns,
        private readonly TemplateSync $templates,
    ) {
    }

    /** @return string what happened (for logs and tests) */
    public function send(int $messageId): string
    {
        $message = Message::query()->with(['customer', 'campaignRun.campaign', 'customerEvent'])->find($messageId);

        if (! $message || $message->status !== MessageStatus::Queued) {
            return 'not_queued';
        }

        if ($message->deadline_at !== null && $message->deadline_at->lte(now())) {
            $this->finish($message, MessageStatus::Expired);

            return 'expired';
        }

        if ($held = $this->sourceHold($message)) {
            if ($held === 'hold') {
                $this->release($message);

                return 'held';
            }

            $this->skip($message, $held);

            return 'skipped';
        }

        if (! $this->gateway->isReady()) {
            $this->release($message);

            return 'held';
        }

        $settings = WhatsAppSettings::current();

        if ($reason = $this->recipientCheck($message, $settings)) {
            $this->skip($message, $reason);

            return 'skipped';
        }

        if (! RateLimiter::attempt(self::RATE_LIMIT_KEY, max(1, (int) $settings->rate_per_minute), fn () => true, 60)) {
            $this->release($message);

            return 'held';
        }

        $claimed = Message::query()
            ->whereKey($message->getKey())
            ->where('status', MessageStatus::Queued->value)
            ->update([
                'status' => MessageStatus::Sending->value,
                'attempts' => DB::raw('attempts + 1'),
                'last_attempt_at' => now(),
                'updated_at' => now(),
            ]);

        if ($claimed !== 1) {
            return 'not_queued';
        }

        $message->refresh();

        return $this->record($message, $this->gateway->send($message->payload));
    }

    /**
     * Whether the message's campaign run or special day still wants it:
     * null = go on, 'hold' = keep it queued for later, otherwise a skip reason.
     */
    private function sourceHold(Message $message): ?string
    {
        if ($message->campaign_run_id !== null) {
            $run = $message->campaignRun;

            if (! $run || $run->status === CampaignRunStatus::Cancelled) {
                return 'run_cancelled';
            }

            return $run->status === CampaignRunStatus::Sending ? null : 'hold';
        }

        if ($message->customer_event_id !== null) {
            $event = $message->customerEvent;

            if (! $event || $event->trashed() || $event->isArchived() || ! $event->reminder_enabled) {
                return 'event_inactive';
            }

            $ruleOn = ReminderRule::query()
                ->active()
                ->where(fn ($query) => $query->whereNull('event_type_id')->orWhere('event_type_id', $event->event_type_id))
                ->exists();

            if (! $ruleOn) {
                return 'reminder_rule_off';
            }
        }

        return null;
    }

    /** Consent and number checks; test messages only go to test numbers. */
    private function recipientCheck(Message $message, WhatsAppSettings $settings): ?string
    {
        if ($message->is_test) {
            $number = $message->recipient();

            return $number && $settings->isTestNumber($number) ? null : 'not_test_number';
        }

        $reason = $this->policy->denialReason($message->customer, $message->purpose, (int) $settings->marketing_gap_days, $message);

        if ($reason !== null) {
            return $reason;
        }

        // The customer may have changed their WhatsApp number since the
        // message was queued: it goes to the current one.
        $current = $message->customer->whatsappNumber();

        if ($current && $current->e164() !== $message->to_e164) {
            $payload = $message->payload;
            $payload['to'] = $current->digits();
            $message->forceFill(['to_e164' => $current->e164(), 'payload' => $payload])->save();
        }

        return null;
    }

    private function record(Message $message, SendOutcome $outcome): string
    {
        if ($outcome->isAccepted()) {
            $message->forceFill([
                'status' => MessageStatus::Sent,
                'provider_message_id' => $outcome->providerMessageId,
                'provider_response' => $outcome->response,
                'sent_at' => now(),
                'error_code' => null,
                'error_group' => null,
                'error_message' => null,
            ])->save();

            $this->afterFinal($message);

            return 'sent';
        }

        if ($outcome->type === SendOutcome::NOT_SENT) {
            // The integration was switched off a moment ago: nothing left.
            $message->forceFill(['status' => MessageStatus::Queued, 'dispatched_at' => null])->save();

            return 'held';
        }

        $failure = $outcome->failure ?? SendFailure::Permanent;
        $errorFields = [
            'provider_response' => $outcome->response,
            'error_code' => $outcome->error?->code !== null ? (string) $outcome->error->code : null,
            'error_group' => $failure,
            'error_message' => $outcome->detail,
        ];

        return match ($failure) {
            SendFailure::Transient => $this->retryOrFail($message, $errorFields),
            SendFailure::Unknown => $this->finish($message, MessageStatus::Unknown, $errorFields, 'unknown'),
            SendFailure::Account => $this->accountProblem($message, $errorFields, $outcome),
            SendFailure::OptedOut => $this->optedOut($message, $errorFields),
            SendFailure::Template => $this->templateProblem($message, $errorFields, $outcome),
            default => $this->finish($message, MessageStatus::Failed, $errorFields, 'failed'),
        };
    }

    /** @param array<string, mixed> $errorFields */
    private function retryOrFail(Message $message, array $errorFields): string
    {
        $delays = array_values((array) config('messaging.retry_delays', [1, 5, 15]));
        $retry = $delays[$message->attempts - 1] ?? null;

        // All retries used.
        if ($retry === null) {
            return $this->finish($message, MessageStatus::Failed, $errorFields, 'failed');
        }

        $next = now()->addMinutes((int) $retry);

        // No time left before the message's last moment.
        if ($message->deadline_at !== null && $next->gte($message->deadline_at)) {
            return $this->finish($message, MessageStatus::Expired, $errorFields, 'expired');
        }

        $message->forceFill($errorFields + [
            'status' => MessageStatus::Queued,
            'next_attempt_at' => $next,
            'dispatched_at' => null,
        ])->save();

        return 'retry';
    }

    /**
     * Token, permission or account refused: this message was not sent and
     * goes back to the queue; all sending stops until an admin fixes it.
     *
     * @param array<string, mixed> $errorFields
     */
    private function accountProblem(Message $message, array $errorFields, SendOutcome $outcome): string
    {
        $message->forceFill($errorFields + ['status' => MessageStatus::Queued, 'dispatched_at' => null])->save();

        $this->guard->suspend($outcome->detail ?? 'Meta hesab xətası');

        return 'suspended';
    }

    /** @param array<string, mixed> $errorFields */
    private function optedOut(Message $message, array $errorFields): string
    {
        $this->finish($message, MessageStatus::Failed, $errorFields);

        if ($message->customer && $message->purpose === ConsentPurpose::Marketing) {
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

        return 'failed';
    }

    /** @param array<string, mixed> $errorFields */
    private function templateProblem(Message $message, array $errorFields, SendOutcome $outcome): string
    {
        // The run is paused first: it must not be closed as "completed" by
        // this very message while the template still needs fixing.
        if ($message->campaignRun) {
            $this->campaigns->pauseRun($message->campaignRun, 'template', $outcome->detail);
        }

        if ($message->template && $outcome->error?->code !== null) {
            $this->templates->applyErrorCode($message->template, $outcome->error->code);
        }

        $this->finish($message, MessageStatus::Failed, $errorFields);

        return 'failed';
    }

    /** @param array<string, mixed> $fields */
    private function finish(Message $message, MessageStatus $status, array $fields = [], string $result = ''): string
    {
        $timestamps = match ($status) {
            MessageStatus::Failed => ['failed_at' => now()],
            default => [],
        };

        $message->forceFill($fields + $timestamps + ['status' => $status])->save();

        $this->afterFinal($message);

        return $result !== '' ? $result : $status->value;
    }

    private function skip(Message $message, string $reason): void
    {
        $message->forceFill(['status' => MessageStatus::Skipped, 'skip_reason' => $reason])->save();

        $this->afterFinal($message);
    }

    /** Stays queued; the dispatcher hands it over again later. */
    private function release(Message $message): void
    {
        Message::query()->whereKey($message->getKey())->update(['dispatched_at' => null]);
    }

    private function afterFinal(Message $message): void
    {
        if ($message->campaign_run_id !== null && $message->campaignRun) {
            $this->campaigns->completeIfDone($message->campaignRun);
        }
    }
}
