<?php

namespace App\Services\Reminders;

use App\Enums\ConsentPurpose;
use App\Enums\MessageStatus;
use App\Enums\TemplatePurpose;
use App\Models\CustomerEvent;
use App\Models\Message;
use App\Models\ReminderRule;
use App\Services\Campaigns\OccurrenceCalculator;
use App\Services\Messaging\Gateway;
use App\Services\Messaging\Outbox;
use App\Services\Messaging\SendPolicy;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Personal-day reminders. Runs every hour: for every special day whose
 * reminder moment (N days before, at HH:MM Baku time, from the matching
 * rule) is within the next 24 hours, it queues one message with the key
 * event:{event}:{date} - so each special day gets at most one reminder a
 * year. Only customers with a reminder consent in force get one, and the
 * consent is checked again right before sending.
 *
 * Nothing is queued while WhatsApp is not connected.
 */
final class ReminderPlanner
{
    public function __construct(
        private readonly Outbox $outbox,
        private readonly SendPolicy $policy,
        private readonly Gateway $gateway,
        private readonly OccurrenceCalculator $dates,
    ) {
    }

    /** @return array{queued: int, skipped: int} */
    public function plan(): array
    {
        $result = ['queued' => 0, 'skipped' => 0];

        if (! $this->gateway->isReady()) {
            return $result;
        }

        $rules = $this->usableRules();

        if ($rules->isEmpty()) {
            return $result;
        }

        $today = BusinessClock::today();
        $maxDays = (int) $rules->max('days_before');

        CustomerEvent::query()
            ->where('reminder_enabled', true)
            ->notArchived()
            ->whereNotNull('next_occurrence_on')
            ->whereBetween('next_occurrence_on', [$today->format('Y-m-d'), $today->addDays($maxDays + 1)->format('Y-m-d')])
            ->whereHas('customer', fn ($query) => $query->active())
            ->with(['customer', 'eventType'])
            ->chunkById(500, function ($events) use ($rules, &$result) {
                foreach ($events as $event) {
                    $outcome = $this->planEvent($event, $rules);

                    if ($outcome !== null) {
                        $result[$outcome]++;
                    }
                }
            });

        return $result;
    }

    /**
     * Active rules whose template can be used, keyed by event type ID
     * ('*' = the rule for every type).
     *
     * @return Collection<string, ReminderRule>
     */
    public function usableRules(): Collection
    {
        return ReminderRule::query()
            ->active()
            ->with(['template', 'eventType'])
            ->get()
            ->filter(fn (ReminderRule $rule) => $rule->template
                && $rule->template->isUsable()
                && $rule->template->purpose === TemplatePurpose::Reminder
                && $rule->template->hasAllSources())
            ->keyBy(fn (ReminderRule $rule) => $rule->event_type_id === null ? '*' : (string) $rule->event_type_id);
    }

    /** @param Collection<string, ReminderRule> $rules */
    public function ruleFor(CustomerEvent $event, Collection $rules): ?ReminderRule
    {
        return $rules->get((string) $event->event_type_id) ?? $rules->get('*');
    }

    /** When the reminder for the event's next date goes out (Baku time). */
    public function sendMoment(CustomerEvent $event, ReminderRule $rule): ?CarbonImmutable
    {
        $occurrence = $event->nextOccurrence();

        return $occurrence ? $this->dates->sendMoment($occurrence, (int) $rule->days_before, (string) $rule->send_time) : null;
    }

    public static function key(CustomerEvent $event, CarbonImmutable $occurrence): string
    {
        return 'event:' . $event->getKey() . ':' . $occurrence->format('Y-m-d');
    }

    /**
     * @param Collection<string, ReminderRule> $rules
     * @return 'queued'|'skipped'|null
     */
    private function planEvent(CustomerEvent $event, Collection $rules): ?string
    {
        $rule = $this->ruleFor($event, $rules);
        $occurrence = $event->nextOccurrence();

        if (! $rule || ! $occurrence) {
            return null;
        }

        $sendAt = $this->dates->sendMoment($occurrence, (int) $rule->days_before, (string) $rule->send_time);
        $deadline = $this->dates->deadline($occurrence);
        $now = CarbonImmutable::now();

        // Queued up to a day ahead; never after the special day is over.
        if ($now->lt($sendAt->subDay()) || $now->gte($deadline)) {
            return null;
        }

        $key = self::key($event, $occurrence);

        if (Message::query()->where('idempotency_key', $key)->exists()) {
            return null;
        }

        if ($this->policy->denialReason($event->customer, ConsentPurpose::EventReminders) !== null) {
            return null;
        }

        $sendFrom = $sendAt->gt($now) ? $sendAt : $now;

        $built = $this->outbox->build($rule->template->snapshot(), [
            'customer' => $event->customer,
            'event' => $event,
            'occurrence' => $occurrence,
            'send_at' => $sendFrom,
        ], $event->customer->whatsappNumber(), [
            'customer_id' => $event->customer_id,
            'purpose' => ConsentPurpose::EventReminders,
            'customer_event_id' => $event->getKey(),
            'idempotency_key' => $key,
            'next_attempt_at' => $sendFrom->utc(),
            'deadline_at' => $deadline->utc(),
        ]);

        $attributes = $built['attributes'];

        if ($built['missing'] !== []) {
            $attributes['status'] = MessageStatus::Skipped;
            $attributes['skip_reason'] = 'missing_variable';
        }

        $message = $this->outbox->queue($attributes);

        if ($message === null) {
            return null;
        }

        return $message->status === MessageStatus::Skipped ? 'skipped' : 'queued';
    }
}
