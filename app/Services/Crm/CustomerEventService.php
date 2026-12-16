<?php

namespace App\Services\Crm;

use App\Enums\Relationship;
use App\Enums\RecordSource;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\CustomerEvent;
use App\Models\EventType;
use App\Models\Order;
use App\Services\AuditActor;
use App\Services\AuditLogger;

class CustomerEventService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * Records the special day a customer described at checkout. The month
     * and day are exactly what the customer entered - never derived from the
     * order or delivery date. If the customer already has the same event
     * (same type, relationship and day), that one is reused.
     */
    public function fromCheckout(
        Customer $customer,
        Order $order,
        EventType $type,
        ?Relationship $relationship,
        ?string $recipientName,
        int $month,
        int $day,
        bool $reminderConsent,
    ): CustomerEvent {
        $actor = AuditActor::customer($customer);
        $recipientName = $recipientName !== null ? mb_substr(trim($recipientName), 0, 150) : null;
        $recipientName = $recipientName === '' ? null : $recipientName;

        $existing = CustomerEvent::query()
            ->where('customer_id', $customer->getKey())
            ->where('event_type_id', $type->getKey())
            ->where('event_month', $month)
            ->where('event_day', $day)
            ->when(
                $relationship,
                fn ($query) => $query->where('relationship', $relationship->value),
                fn ($query) => $query->whereNull('relationship'),
            )
            ->notArchived()
            ->first();

        if ($existing) {
            if ($reminderConsent && ! $existing->reminder_enabled) {
                $existing->reminder_enabled = true;
            }

            if ($existing->recipient_name === null && $recipientName !== null) {
                $existing->recipient_name = $recipientName;
            }

            if ($existing->isDirty()) {
                $existing->save();

                $this->audit->record(
                    'event.updated',
                    $existing,
                    $customer,
                    AuditLogger::changesOf($existing),
                    ['order_id' => $order->getKey()],
                    $actor,
                );
            }

            return $existing;
        }

        $event = CustomerEvent::create([
            'customer_id' => $customer->getKey(),
            'event_type_id' => $type->getKey(),
            'recipient_name' => $recipientName,
            'relationship' => $relationship,
            'event_month' => $month,
            'event_day' => $day,
            'event_year' => null,
            'is_recurring' => true,
            'reminder_enabled' => $reminderConsent,
            'marketing_enabled' => false,
            'source' => RecordSource::Checkout,
            'source_order_id' => $order->getKey(),
        ]);

        $this->audit->record(
            'event.created',
            $event,
            $customer,
            metadata: [
                'source' => RecordSource::Checkout->value,
                'order_id' => $order->getKey(),
                'event_type' => $type->key,
                'month' => $month,
                'day' => $day,
            ],
            actor: $actor,
        );

        return $event;
    }

    /**
     * An event entered by an admin in the CRM. The admin is the source of
     * the date, so the event counts as verified from the start.
     *
     * @param array<string, mixed> $data validated CustomerEventRequest data
     */
    public function createByAdmin(Customer $customer, array $data, Admin $admin): CustomerEvent
    {
        $event = CustomerEvent::create($this->attributes($data) + [
            'customer_id' => $customer->getKey(),
            'source' => RecordSource::Admin,
            'created_by_admin_id' => $admin->getKey(),
            'verified_at' => now(),
            'verified_by_admin_id' => $admin->getKey(),
        ]);

        $this->audit->record('event.created', $event, $customer, metadata: ['source' => RecordSource::Admin->value]);

        return $event;
    }

    /** @param array<string, mixed> $data validated CustomerEventRequest data */
    public function updateByAdmin(CustomerEvent $event, array $data): CustomerEvent
    {
        $event->fill($this->attributes($data));

        if ($event->isDirty()) {
            $event->save();

            $this->audit->record('event.updated', $event, $event->customer_id, AuditLogger::changesOf($event));
        }

        return $event;
    }

    /** Stops reminders for the event; it stays in the customer's history. */
    public function archive(CustomerEvent $event, ?string $reason): void
    {
        if ($event->isArchived()) {
            return;
        }

        $event->forceFill([
            'archived_at' => now(),
            'archive_reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null,
        ])->save();

        $this->audit->record('event.archived', $event, $event->customer_id, metadata: ['reason' => $event->archive_reason]);
    }

    public function restore(CustomerEvent $event): void
    {
        if (! $event->isArchived()) {
            return;
        }

        $event->forceFill(['archived_at' => null, 'archive_reason' => null]);
        $event->refreshNextOccurrence();
        $event->save();

        $this->audit->record('event.restored', $event, $event->customer_id);
    }

    /** An admin confirms a date the customer gave at checkout. */
    public function verify(CustomerEvent $event, Admin $admin): void
    {
        if ($event->verified_at !== null) {
            return;
        }

        $event->forceFill(['verified_at' => now(), 'verified_by_admin_id' => $admin->getKey()])->save();

        $this->audit->record('event.verified', $event, $event->customer_id);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $recurring = (bool) ($data['is_recurring'] ?? true);
        $recipient = isset($data['recipient_name']) ? trim((string) $data['recipient_name']) : '';

        return [
            'event_type_id' => (int) $data['event_type_id'],
            'recipient_name' => $recipient === '' ? null : mb_substr($recipient, 0, 150),
            'relationship' => ($data['relationship'] ?? null) ?: null,
            'event_month' => (int) $data['event_month'],
            'event_day' => (int) $data['event_day'],
            // A yearly event has no year; a one-off event must have one.
            'event_year' => $recurring ? null : (int) $data['event_year'],
            'is_recurring' => $recurring,
            'reminder_enabled' => (bool) ($data['reminder_enabled'] ?? false),
            'marketing_enabled' => (bool) ($data['marketing_enabled'] ?? false),
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
        ];
    }
}
