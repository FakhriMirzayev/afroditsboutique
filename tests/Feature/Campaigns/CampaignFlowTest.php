<?php

namespace Tests\Feature\Campaigns;

use App\Enums\AdminRole;
use App\Enums\CampaignRunStatus;
use App\Enums\CampaignStatus;
use App\Enums\ConsentPurpose;
use App\Enums\CustomerStatus;
use App\Enums\MessageStatus;
use App\Models\CampaignRun;
use App\Models\Message;
use App\Services\Campaigns\CampaignControl;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\MessagingTestCase;

/**
 * A holiday campaign from "activate" to "sent": planning, starting,
 * preparing the audience, sending, and what happens when it is paused,
 * cancelled or the holiday is over.
 */
class CampaignFlowTest extends MessagingTestCase
{
    use RefreshDatabase;

    /** 8 March 2027, 10:00 Baku, two days before the holiday. */
    private const SEND_AT = '2027-03-06 10:00:00';

    public function test_an_active_campaign_is_planned_once_for_the_next_holiday(): void
    {
        $campaign = $this->campaign();
        $campaign->forceFill(['status' => CampaignStatus::Active])->save();

        Artisan::call('campaigns:plan');
        Artisan::call('campaigns:plan');

        $this->assertSame(1, CampaignRun::query()->count());

        $run = CampaignRun::sole();
        $this->assertSame(CampaignRunStatus::Scheduled, $run->status);
        $this->assertSame('2027-03-08', $run->holidayDay()->format('Y-m-d'));
        $this->assertSame(
            self::SEND_AT,
            $run->scheduled_at->setTimezone('Asia/Baku')->format('Y-m-d H:i:s'),
        );
        // Nothing is sent before its time, and no message row exists yet.
        $this->assertSame(0, Message::count());
    }

    public function test_a_draft_or_a_switched_off_holiday_plans_nothing(): void
    {
        $this->campaign();

        Artisan::call('campaigns:plan');
        $this->assertSame(0, CampaignRun::query()->count());

        $holiday = $this->holiday(['name' => 'Novruz', 'is_active' => false]);
        $campaign = $this->campaign(['name' => 'Novruz kampaniyası', 'holiday_id' => $holiday->getKey()]);
        $campaign->forceFill(['status' => CampaignStatus::Active])->save();

        Artisan::call('campaigns:plan');
        $this->assertSame(0, CampaignRun::query()->count());
    }

    public function test_a_moving_holiday_without_this_years_date_plans_nothing_and_is_planned_once_it_is_entered(): void
    {
        $holiday = $this->holiday([
            'name' => 'Novruz bayramı',
            'date_type' => \App\Enums\HolidayDateType::Variable,
            'month' => null,
            'day' => null,
        ]);

        $campaign = $this->campaign(['holiday_id' => $holiday->getKey()]);
        $campaign->forceFill(['status' => CampaignStatus::Active])->save();

        Artisan::call('campaigns:plan');
        $this->assertSame(0, CampaignRun::query()->count());

        $holiday->dates()->create(['year' => 2027, 'date' => '2027-03-20']);

        Artisan::call('campaigns:plan');

        $run = CampaignRun::sole();
        $this->assertSame('2027-03-20', $run->holidayDay()->format('Y-m-d'));
    }

    public function test_the_run_waits_at_no_integration_while_whatsapp_is_not_connected_and_nothing_is_recorded_as_sent(): void
    {
        $this->customer();
        $campaign = $this->campaign();
        $campaign->forceFill(['status' => CampaignStatus::Active])->save();

        Artisan::call('campaigns:plan');
        $this->travelTo(CarbonImmutable::parse(self::SEND_AT, 'Asia/Baku')->addMinute());
        Artisan::call('campaigns:launch-due');

        $run = CampaignRun::sole();
        $this->assertSame(CampaignRunStatus::NoIntegration, $run->status);
        $this->assertSame(0, Message::count());

        // Connected afterwards: an administrator continues the run.
        $this->connectWhatsApp();
        $this->fakeAccepted();

        $this->actingAs($this->admin(AdminRole::Admin, 'admin@example.test'), 'admin')
            ->post("/admin/campaigns/{$campaign->id}/runs/{$run->id}/resume")
            ->assertRedirect();

        Artisan::call('campaigns:launch-due');

        $this->assertSame(CampaignRunStatus::Sending, CampaignRun::sole()->status);
        $this->assertSame(1, Message::count());
    }

    public function test_only_customers_with_marketing_consent_get_one_message_each(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();

        $willing = $this->customer();
        $withoutConsent = $this->customer([
            'phone_e164' => '+994502222222',
            'full_name' => 'Rəşad Quliyev',
        ], []);
        $reminderOnly = $this->customer([
            'phone_e164' => '+994503333333',
            'full_name' => 'Nigar Əliyeva',
        ], [ConsentPurpose::EventReminders]);
        $blocked = $this->customer([
            'phone_e164' => '+994504444444',
            'full_name' => 'Bloklanmış',
            'status' => CustomerStatus::Blocked,
        ]);

        $run = $this->launchRun();

        $this->assertSame(CampaignRunStatus::Sending, $run->status);
        $this->assertSame(1, Message::count());

        $message = Message::sole();
        $this->assertSame($willing->id, $message->customer_id);
        $this->assertSame(ConsentPurpose::Marketing, $message->purpose);
        $this->assertSame('run:' . $run->id . ':customer:' . $willing->id, $message->idempotency_key);
        $this->assertSame('+994501234567', $message->to_e164);
        $this->assertStringContainsString('Aysel', (string) $message->rendered_body);

        foreach ([$withoutConsent, $reminderOnly, $blocked] as $customer) {
            $this->assertDatabaseMissing('messages', ['customer_id' => $customer->id]);
        }

        // Preparing the same run again never adds a second message.
        \App\Jobs\PrepareCampaignRun::dispatch($run->id);
        $this->assertSame(1, Message::count());
    }

    public function test_a_customer_with_several_orders_still_gets_one_message(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();

        $customer = $this->customer();
        $this->order($customer, '2026-03-07');
        $this->order($customer, '2026-03-08');

        $holiday = $this->holiday();
        $campaign = $this->campaign([
            'holiday_id' => $holiday->getKey(),
            'audience_type' => \App\Enums\AudienceType::OrderedForHoliday,
            'audience_filters' => ['holiday_id' => $holiday->getKey(), 'window_days' => 3],
        ]);

        $run = $this->launchRun($campaign);

        $this->assertSame(1, $run->messages()->count());
    }

    public function test_a_message_accepted_by_meta_is_sent_once_and_the_run_completes(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted('wamid.ABC123');
        $this->customer();

        $run = $this->launchRun();

        Artisan::call('messages:dispatch');

        $message = Message::sole();
        $this->assertSame(MessageStatus::Sent, $message->status);
        $this->assertSame('wamid.ABC123', $message->provider_message_id);
        $this->assertNotNull($message->sent_at);
        $this->assertSame(1, $message->attempts);
        // Meta's real answer is kept; nothing is invented.
        $this->assertSame(['messages' => [['id' => 'wamid.ABC123']]], $message->provider_response);

        $payload = $this->sentPayload();
        $this->assertSame('994501234567', $payload['to']);
        $this->assertSame('bayram_tebrik', $payload['template']['name']);

        $run->refresh();
        $this->assertSame(CampaignRunStatus::Completed, $run->status);
        $this->assertSame(1, $run->count(MessageStatus::Sent));

        // A second round sends nothing more.
        Artisan::call('messages:dispatch');
        $this->assertSame(1, $this->messageRequestCount());
    }

    public function test_consent_withdrawn_after_the_message_was_queued_stops_it(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();
        $customer = $this->customer();

        $this->launchRun();

        app(\App\Services\Crm\ConsentService::class)->revoke(
            $customer,
            ConsentPurpose::Marketing,
            \App\Enums\Channel::WhatsApp,
            \App\Enums\ConsentSource::Admin,
            'Test: müştəri istəmir',
        );

        Artisan::call('messages:dispatch');

        $message = Message::sole();
        $this->assertSame(MessageStatus::Skipped, $message->status);
        $this->assertSame('no_consent', $message->skip_reason);
        $this->assertNull($message->provider_message_id);
    }

    public function test_pausing_a_run_holds_its_messages_and_resuming_sends_them(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();
        $this->customer();
        $admin = $this->admin(AdminRole::Admin, 'admin@example.test');

        $run = $this->launchRun();

        $this->actingAs($admin, 'admin')
            ->post("/admin/campaigns/{$run->campaign_id}/runs/{$run->id}/pause")
            ->assertRedirect();

        Artisan::call('messages:dispatch');

        $this->assertSame(MessageStatus::Queued, Message::sole()->status);
        $this->assertSame(CampaignRunStatus::Paused, $run->fresh()->status);

        $this->actingAs($admin, 'admin')
            ->post("/admin/campaigns/{$run->campaign_id}/runs/{$run->id}/resume")
            ->assertRedirect();

        Artisan::call('messages:dispatch');

        $this->assertSame(MessageStatus::Sent, Message::sole()->status);
    }

    public function test_cancelling_a_run_cancels_the_waiting_messages(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();
        $this->customer();

        $run = $this->launchRun();

        $this->actingAs($this->admin(AdminRole::Admin, 'admin@example.test'), 'admin')
            ->post("/admin/campaigns/{$run->campaign_id}/runs/{$run->id}/cancel")
            ->assertRedirect();

        Artisan::call('messages:dispatch');

        $message = Message::sole();
        $this->assertSame(MessageStatus::Cancelled, $message->status);
        $this->assertSame(CampaignRunStatus::Cancelled, $run->fresh()->status);
    }

    public function test_deactivating_a_campaign_cancels_the_waiting_messages_and_activating_it_again_continues_them(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();
        $this->customer();
        $admin = $this->admin(AdminRole::Admin, 'admin@example.test');

        $run = $this->launchRun();
        $campaign = $run->campaign;

        app(CampaignControl::class)->deactivate($campaign, $admin);

        $this->assertSame(MessageStatus::Cancelled, Message::sole()->status);
        $this->assertSame(CampaignRunStatus::Cancelled, $run->fresh()->status);

        $this->assertSame([], app(CampaignControl::class)->activate($campaign->fresh(), $admin));

        $this->assertSame(MessageStatus::Queued, Message::sole()->status);
        $this->assertSame(CampaignRunStatus::Sending, $run->fresh()->status);
        $this->assertSame(1, Message::count());

        Artisan::call('messages:dispatch');
        $this->assertSame(MessageStatus::Sent, Message::sole()->status);
    }

    public function test_nothing_is_sent_once_the_holiday_is_over(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();
        $this->customer();

        $run = $this->launchRun();

        // The holiday day ends: queued messages expire with the run.
        $this->travelTo(CarbonImmutable::parse('2027-03-09 00:30:00', 'Asia/Baku'));

        Artisan::call('campaigns:launch-due');
        Artisan::call('messages:expire');

        $this->assertSame(CampaignRunStatus::Expired, $run->fresh()->status);
        $this->assertSame(MessageStatus::Expired, Message::sole()->status);

        Artisan::call('messages:dispatch');
        $this->assertSame(MessageStatus::Expired, Message::sole()->status);
    }

    public function test_the_frequency_limit_keeps_a_second_campaign_from_writing_to_the_same_customer(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();
        $this->customer();

        $this->launchRun();
        Artisan::call('messages:dispatch');
        $this->assertSame(MessageStatus::Sent, Message::sole()->status);

        // A second holiday the next day, same audience.
        $second = $this->campaign([
            'name' => 'İkinci kampaniya',
            'holiday_id' => $this->holiday(['name' => 'Yeni bayram', 'month' => 3, 'day' => 9])->getKey(),
            'message_template_id' => \App\Models\MessageTemplate::query()->value('id'),
            'days_before' => 0,
            'send_time' => '09:00',
        ]);
        $second->forceFill(['status' => CampaignStatus::Active])->save();

        Artisan::call('campaigns:plan');
        $this->travelTo(CarbonImmutable::parse('2027-03-09 09:01:00', 'Asia/Baku'));
        Artisan::call('campaigns:launch-due');

        $this->assertSame(1, Message::count());
        $this->assertSame(0, $second->runs()->sole()->messages()->count());
    }

    public function test_the_run_page_shows_the_real_statuses_of_every_recipient(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted('wamid.RUN1');
        $this->customer();
        $this->customer(['phone_e164' => '+994502222222', 'full_name' => 'Rəşad Quliyev'], []);

        $run = $this->launchRun();
        Artisan::call('messages:dispatch');

        $owner = $this->admin();

        $this->actingAs($owner, 'admin')
            ->get("/admin/campaigns/{$run->campaign_id}/runs/{$run->id}")
            ->assertOk()
            ->assertSee('Aysel Məmmədova')
            ->assertSee('Göndərildi')
            // The customer without consent is not on the list at all.
            ->assertDontSee('Rəşad Quliyev')
            ->assertSee('Son göndərmə vaxtı');

        // Filtering by status keeps the page honest.
        $this->actingAs($owner, 'admin')
            ->get("/admin/campaigns/{$run->campaign_id}/runs/{$run->id}?status=failed")
            ->assertOk()
            ->assertSee('Bu statusda mesaj yoxdur');

        $this->actingAs($owner, 'admin')
            ->get("/admin/campaigns/{$run->campaign_id}")
            ->assertOk()
            ->assertSee('1 göndərildi');
    }

    /** Activates the campaign, plans it and starts the run at its send time. */
    private function launchRun(?\App\Models\Campaign $campaign = null): CampaignRun
    {
        $campaign ??= $this->campaign();
        $campaign->forceFill(['status' => CampaignStatus::Active])->save();

        Artisan::call('campaigns:plan');

        $this->travelTo(CarbonImmutable::parse(self::SEND_AT, 'Asia/Baku')->addMinute());

        Artisan::call('campaigns:launch-due');

        return $campaign->runs()->sole()->refresh();
    }

    private function order(\App\Models\Customer $customer, string $deliveryDate): \App\Models\Order
    {
        return \App\Models\Order::create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->full_name,
            'customer_phone' => $customer->phone_e164,
            'delivery_address' => 'Bakı, Test küçəsi 1',
            'delivery_date' => $deliveryDate,
            'delivery_time' => '10:00 - 12:00',
            'total_price' => 60,
            'status' => 'completed',
        ]);
    }
}
