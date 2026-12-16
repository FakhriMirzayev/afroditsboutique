<?php

namespace App\Services\Messaging;

use App\Enums\CampaignRunStatus;
use App\Enums\MessageStatus;
use App\Jobs\SendMessage;
use App\Models\CampaignRun;
use App\Models\Message;
use App\Models\WhatsAppSettings;
use App\Support\Phone\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;

/**
 * Creating message rows and handing them to the queue.
 *
 * Every message is first written to `messages` with an idempotency key
 * (run:{run}:customer:{customer}, event:{event}:{date}, ...), so the same
 * message can never be created twice. Every minute dispatchDue() hands the
 * messages that are due to the queue - no more than the per-minute rate and
 * the 24-hour limit allow - and the queue worker sends them one by one.
 */
final class Outbox
{
    public function __construct(
        private readonly TemplateRenderer $renderer,
        private readonly TemplateValues $values,
    ) {
    }

    /**
     * The row for one message (not saved yet).
     *
     * @param array<string, mixed> $snapshot MessageTemplate::snapshot()
     * @param array<string, mixed> $context TemplateValues context, plus media_id
     * @param array<string, mixed> $attributes the rest of the row
     * @return array{attributes: array<string, mixed>, missing: list<string>}
     */
    public function build(array $snapshot, array $context, PhoneNumber $to, array $attributes): array
    {
        $resolved = $this->values->resolve($snapshot, $context);
        $mediaId = isset($context['media_id']) && is_string($context['media_id']) ? $context['media_id'] : null;
        $missing = $resolved['missing'];

        if (($snapshot['header_type'] ?? 'none') === 'image' && $mediaId === null) {
            $missing[] = 'Şəkil';
        }

        return [
            'attributes' => $attributes + [
                'message_template_id' => $snapshot['id'] ?? null,
                'to_e164' => $to->e164(),
                'payload' => $this->renderer->payload($snapshot, $resolved['values'], $to->digits(), $resolved['url_suffix'], $mediaId),
                'rendered_body' => $this->renderer->preview($snapshot, $resolved['values'], $resolved['url_suffix']),
            ],
            'missing' => $missing,
        ];
    }

    /**
     * Saves one message unless a message with the same key exists.
     *
     * @param array<string, mixed> $attributes
     * @return Message|null null when the key was already taken
     */
    public function queue(array $attributes): ?Message
    {
        $attributes += ['status' => MessageStatus::Queued, 'next_attempt_at' => now()];

        $message = Message::query()->createOrFirst(
            ['idempotency_key' => $attributes['idempotency_key']],
            $attributes,
        );

        return $message->wasRecentlyCreated ? $message : null;
    }

    /**
     * Inserts many rows at once; rows whose key exists are skipped.
     *
     * @param list<array<string, mixed>> $rows
     */
    public function queueMany(array $rows): int
    {
        if ($rows === []) {
            return 0;
        }

        $now = now();

        $rows = array_map(fn (array $row) => array_merge([
            'status' => MessageStatus::Queued->value,
            'skip_reason' => null,
            'attempts' => 0,
            'is_test' => false,
            'next_attempt_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], $row, [
            'payload' => json_encode($row['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]), $rows);

        return Message::query()->insertOrIgnore($rows);
    }

    /** Hands the messages that are due to the queue. @return int how many */
    public function dispatchDue(?WhatsAppSettings $settings = null): int
    {
        $settings ??= WhatsAppSettings::current();

        if (! $settings->isReady()) {
            return 0;
        }

        $now = now();
        $budget = max(1, (int) $settings->rate_per_minute)
            - Message::query()->where('dispatched_at', '>', $now->copy()->subSeconds(60))->count();

        if ((int) $settings->daily_limit > 0) {
            $budget = min($budget, (int) $settings->daily_limit - $this->recipientsInLast24Hours());
        }

        if ($budget <= 0) {
            return 0;
        }

        $ids = $this->due($now)->limit($budget)->pluck('id')->all();

        if ($ids === []) {
            return 0;
        }

        Message::query()->whereKey($ids)->update(['dispatched_at' => $now]);

        foreach ($ids as $id) {
            SendMessage::dispatch((int) $id);
        }

        return count($ids);
    }

    /** Distinct numbers Meta accepted a message for in the last 24 hours. */
    public function recipientsInLast24Hours(): int
    {
        return Message::query()
            ->where('sent_at', '>=', now()->subDay())
            ->distinct()
            ->count('to_e164');
    }

    /** Queued messages whose last moment passed: "vaxtı keçib". @return int */
    public function expireOverdue(): int
    {
        return Message::query()
            ->where('status', MessageStatus::Queued->value)
            ->whereNotNull('deadline_at')
            ->where('deadline_at', '<=', now())
            ->update(['status' => MessageStatus::Expired->value, 'updated_at' => now()]);
    }

    /**
     * Messages left in "sending" (the process stopped between the API call
     * and saving Meta's answer): it is not known whether they went out, so
     * they become "unknown" and are never sent again automatically.
     */
    public function markStaleAsUnknown(): int
    {
        return Message::query()
            ->where('status', MessageStatus::Sending->value)
            ->where('last_attempt_at', '<', now()->subMinutes((int) config('messaging.stale_sending_minutes', 10)))
            ->update([
                'status' => MessageStatus::Unknown->value,
                'error_group' => 'unknown',
                'error_message' => 'Göndəriş prosesi yarımçıq kəsildi; Meta-nın mesajı alıb-almadığı bilinmir. Avtomatik təkrar göndərilmir.',
                'updated_at' => now(),
            ]);
    }

    private function due(\DateTimeInterface $now): Builder
    {
        $stale = now()->subMinutes((int) config('messaging.redispatch_after_minutes', 15));

        return Message::query()
            ->where('status', MessageStatus::Queued->value)
            ->where(fn (Builder $query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now))
            ->where(fn (Builder $query) => $query->whereNull('deadline_at')->orWhere('deadline_at', '>', $now))
            ->where(fn (Builder $query) => $query->whereNull('dispatched_at')->orWhere('dispatched_at', '<', $stale))
            // Campaign messages only while their run is sending (not paused).
            ->where(fn (Builder $query) => $query
                ->whereNull('campaign_run_id')
                ->orWhereIn('campaign_run_id', CampaignRun::query()->select('id')->where('status', CampaignRunStatus::Sending->value)))
            ->orderBy('next_attempt_at')
            ->orderBy('id');
    }
}
