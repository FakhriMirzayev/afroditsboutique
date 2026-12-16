<?php

namespace Tests\Feature\Messaging;

use App\Enums\ConsentPurpose;
use App\Enums\MessageStatus;
use App\Models\CustomerEvent;
use App\Models\EventType;
use App\Models\Message;
use App\Models\ReminderRule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\MessagingTestCase;

/**
 * Personal-day reminders: one message per special day per year, only with a
 * reminder consent, only while a rule is switched on, and nothing at all
 * while WhatsApp is not connected.
 */
class ReminderPlannerTest extends MessagingTestCase
{
    use RefreshDatabase;

    private function rule(array $attributes = []): ReminderRule
    {
        return ReminderRule::create(array_merge([
            'event_type_id' => null,
            'days_before' => 3,
            'send_time' => '10:00',
            'message_template_id' => $attributes['message_template_id'] ?? $this->reminderTemplate()->getKey(),
            'is_active' => true,
        ], $attributes));
    }

    /** A birthday on 16 October 2026 (three days after "today"). */
    private function event(array $attributes = [], array $consents = [ConsentPurpose::EventReminders]): CustomerEvent
    {
        return CustomerEvent::create(array_merge([
            'customer_id' => $attributes['customer_id'] ?? $this->customer([], $consents)->getKey(),
            'event_type_id' => EventType::query()->where('key', 'birthday')->value('id'),
            'recipient_name' => 'Aysel',
            'event_month' => 10,
            'event_day' => 16,
            'is_recurring' => true,
            'reminder_enabled' => true,
            'source' => 'admin',
        ], $attributes));
    }

    public function test_one_reminder_is_queued_for_the_special_day_and_never_a_second_one(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();
        $this->rule();
        $event = $this->event();

        Artisan::call('reminders:plan');
        Artisan::call('reminders:plan');

        $message = Message::query()->sole();
        $this->assertSame(1, Message::query()->count());
        $this->assertSame('event:' . $event->id . ':2026-10-16', $message->idempotency_key);
        $this->assertSame(ConsentPurpose::EventReminders, $message->purpose);
        $this->assertSame(MessageStatus::Queued, $message->status);
        $this->assertSame(
            '2026-10-13 10:00',
            $message->next_attempt_at->setTimezone('Asia/Baku')->format('Y-m-d H:i'),
        );
        $this->assertStringContainsString('Ad günü', (string) $message->rendered_body);
        $this->assertStringContainsString('3 gün sonra', (string) $message->rendered_body);
    }

    public function test_it_is_sent_at_its_time_and_the_deadline_is_the_end_of_the_special_day(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted('wamid.REM1');
        $this->rule();
        $this->event();

        Artisan::call('reminders:plan');

        $this->travelTo(CarbonImmutable::parse('2026-10-13 10:01:00', 'Asia/Baku'));
        Artisan::call('messages:dispatch');

        $message = Message::query()->sole();
        $this->assertSame(MessageStatus::Sent, $message->status);
        $this->assertSame('wamid.REM1', $message->provider_message_id);
        $this->assertSame(
            '2026-10-16 23:59',
            $message->deadline_at->setTimezone('Asia/Baku')->format('Y-m-d H:i'),
        );
    }

    public function test_nothing_is_queued_without_a_reminder_consent_or_with_the_rule_switched_off(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();
        $rule = $this->rule();

        // Marketing consent is not a reminder consent.
        $this->event([], [ConsentPurpose::Marketing]);

        Artisan::call('reminders:plan');
        $this->assertSame(0, Message::query()->count());

        $rule->forceFill(['is_active' => false])->save();
        $this->event(['customer_id' => $this->customer(['phone_e164' => '+994502222222'], [ConsentPurpose::EventReminders])->getKey()]);

        Artisan::call('reminders:plan');
        $this->assertSame(0, Message::query()->count());
    }

    public function test_an_archived_or_switched_off_special_day_gets_no_reminder(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();
        $this->rule();

        $this->event(['reminder_enabled' => false]);
        $this->event([
            'customer_id' => $this->customer(['phone_e164' => '+994502222222'], [ConsentPurpose::EventReminders])->getKey(),
            'archived_at' => now(),
        ]);

        Artisan::call('reminders:plan');

        $this->assertSame(0, Message::query()->count());
    }

    public function test_a_rule_for_the_day_type_wins_over_the_rule_for_all_types(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();

        $this->rule();
        $birthdayTemplate = $this->reminderTemplate(['name' => 'ad_gunu_xatirlatma']);
        $birthdayType = EventType::query()->where('key', 'birthday')->value('id');
        $this->rule(['event_type_id' => $birthdayType, 'days_before' => 1, 'message_template_id' => $birthdayTemplate->getKey()]);

        $this->event();

        // One day before: the birthday rule decides, so nothing yet today.
        Artisan::call('reminders:plan');
        $this->assertSame(0, Message::query()->count());

        $this->travelTo(CarbonImmutable::parse('2026-10-14 12:00:00', 'Asia/Baku'));
        Artisan::call('reminders:plan');

        $message = Message::query()->sole();
        $this->assertSame($birthdayTemplate->id, $message->message_template_id);
        $this->assertStringContainsString('sabah', (string) $message->rendered_body);
    }

    public function test_nothing_is_queued_while_whatsapp_is_not_connected(): void
    {
        $this->rule();
        $this->event();

        Artisan::call('reminders:plan');

        $this->assertSame(0, Message::query()->count());
    }

    public function test_the_frequency_limit_does_not_hold_back_a_reminder(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();
        $this->rule();
        $event = $this->event([], [ConsentPurpose::EventReminders, ConsentPurpose::Marketing]);

        // A marketing message went out today; a reminder is not marketing.
        Message::create([
            'customer_id' => $event->customer_id,
            'purpose' => ConsentPurpose::Marketing,
            'to_e164' => '+994501234567',
            'payload' => ['to' => '994501234567'],
            'status' => MessageStatus::Sent,
            'sent_at' => now(),
            'attempts' => 1,
            'idempotency_key' => 'test:marketing-today',
        ]);

        Artisan::call('reminders:plan');

        $this->assertSame(1, Message::query()->where('purpose', ConsentPurpose::EventReminders->value)->count());
    }
}
