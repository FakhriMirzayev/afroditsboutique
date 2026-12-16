<?php

namespace Tests\Feature\Messaging;

use App\Enums\CampaignRunStatus;
use App\Enums\CampaignStatus;
use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentStatus;
use App\Enums\MessageStatus;
use App\Enums\SendFailure;
use App\Enums\TemplateStatus;
use App\Models\CampaignRun;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WhatsAppSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\Support\MessagingTestCase;

/**
 * What the shop does with Meta's refusals: retry, stop, withdraw a consent,
 * pause the run, suspend the whole integration. Nothing is ever recorded as
 * sent unless Meta accepted it.
 */
class SendFailureTest extends MessagingTestCase
{
    use RefreshDatabase;

    private const SEND_AT = '2027-03-06 10:00:00';

    public function test_a_rate_limit_error_is_retried_three_times_and_then_fails(): void
    {
        $this->connectWhatsApp();
        $this->fakeRejected(130429, 'Rate limit hit');
        $this->customer();
        $this->launchRun();

        Artisan::call('messages:dispatch');

        $message = Message::sole();
        $this->assertSame(MessageStatus::Queued, $message->status);
        $this->assertSame(1, $message->attempts);
        $this->assertSame(SendFailure::Transient, $message->error_group);
        $this->assertSame('130429', $message->error_code);
        $this->assertSame(
            now()->addMinute()->format('Y-m-d H:i'),
            $message->next_attempt_at->format('Y-m-d H:i'),
        );

        // 1, 5 and 15 minutes later; after the third refusal it is final.
        foreach ([2, 7, 25] as $minutes) {
            $this->travelTo(CarbonImmutable::parse(self::SEND_AT, 'Asia/Baku')->addMinutes($minutes));
            Artisan::call('messages:dispatch');
        }

        $message = Message::sole();
        $this->assertSame(MessageStatus::Failed, $message->status);
        $this->assertSame(4, $message->attempts);
        $this->assertNotNull($message->failed_at);
        $this->assertNull($message->provider_message_id);
    }

    public function test_a_recipient_who_stopped_marketing_messages_loses_the_consent_with_proof(): void
    {
        $this->connectWhatsApp();
        $this->fakeRejected(131050, 'Message not sent: user stopped marketing messages');
        $customer = $this->customer();
        $this->launchRun();

        Artisan::call('messages:dispatch');

        $this->assertSame(MessageStatus::Failed, Message::sole()->status);
        $this->assertFalse($customer->fresh()->hasConsent(ConsentPurpose::Marketing, Channel::WhatsApp));

        $this->assertDatabaseHas('customer_consents', [
            'customer_id' => $customer->id,
            'purpose' => ConsentPurpose::Marketing->value,
            'status' => ConsentStatus::Revoked->value,
        ]);

        // The proof: who withdrew it, where and with what wording.
        $this->assertDatabaseHas('consent_events', [
            'customer_id' => $customer->id,
            'purpose' => ConsentPurpose::Marketing->value,
            'action' => 'revoked',
            'source' => 'whatsapp_preferences',
        ]);

        // The reminder consent is untouched: only marketing was refused.
        $this->assertTrue($customer->fresh()->hasConsent(ConsentPurpose::EventReminders, Channel::WhatsApp)
            || ! $customer->fresh()->consents()->where('purpose', ConsentPurpose::EventReminders->value)->exists());
    }

    public function test_a_number_that_cannot_receive_messages_fails_once_with_its_reason(): void
    {
        $this->connectWhatsApp();
        $this->fakeRejected(131026, 'Message undeliverable');
        $this->customer();
        $this->launchRun();

        Artisan::call('messages:dispatch');

        $message = Message::sole();
        $this->assertSame(MessageStatus::Failed, $message->status);
        $this->assertSame(SendFailure::Unreachable, $message->error_group);
        $this->assertSame(1, $message->attempts);
        $this->assertStringContainsString('131026', (string) $message->problem());
    }

    public function test_a_template_error_pauses_the_run_for_a_fix(): void
    {
        $this->connectWhatsApp();
        $this->fakeRejected(132015, 'Template is paused');
        $this->customer();
        $run = $this->launchRun();

        Artisan::call('messages:dispatch');

        $run->refresh();
        $this->assertSame(CampaignRunStatus::Paused, $run->status);
        $this->assertSame('template', $run->pause_reason);
        $this->assertSame(MessageStatus::Failed, Message::sole()->status);
        $this->assertSame(TemplateStatus::Paused, MessageTemplate::sole()->status);
    }

    public function test_a_token_error_suspends_all_sending_and_keeps_the_message_in_the_queue(): void
    {
        $this->connectWhatsApp();
        $this->fakeRejected(190, 'Invalid OAuth access token', 401);
        $this->customer();
        $run = $this->launchRun();

        Artisan::call('messages:dispatch');

        $settings = WhatsAppSettings::sole();
        $this->assertNotNull($settings->suspended_at);
        $this->assertFalse($settings->isReady());
        $this->assertSame('suspended', $settings->state());

        $this->assertSame(CampaignRunStatus::Paused, $run->fresh()->status);

        $message = Message::sole();
        $this->assertSame(MessageStatus::Queued, $message->status);
        $this->assertNull($message->sent_at);

        // Nothing else is sent while the integration is suspended.
        Artisan::call('messages:dispatch');
        $this->assertSame(1, $this->messageRequestCount());
    }

    public function test_a_message_cut_off_mid_send_becomes_unknown_and_is_never_sent_again_by_itself(): void
    {
        $this->connectWhatsApp();
        $this->fakeAccepted();
        $this->customer();
        $run = $this->launchRun();

        // The process stopped between Meta's call and saving its answer.
        Message::query()->update([
            'status' => MessageStatus::Sending->value,
            'attempts' => 1,
            'last_attempt_at' => now()->subMinutes(30),
        ]);

        Artisan::call('messages:expire');

        $message = Message::sole();
        $this->assertSame(MessageStatus::Unknown, $message->status);
        $this->assertNull($message->sent_at);

        Artisan::call('messages:dispatch');
        $this->assertSame(0, $this->messageRequestCount());
        $this->assertSame(CampaignRunStatus::Completed, $run->fresh()->status);
    }

    public function test_the_daily_limit_holds_the_rest_of_the_messages_back(): void
    {
        $this->connectWhatsApp(['daily_limit' => 1]);
        $this->fakeAccepted();
        $this->customer();
        $this->customer(['phone_e164' => '+994502222222', 'full_name' => 'Rəşad Quliyev']);

        $this->launchRun();
        $this->assertSame(2, Message::query()->count());

        Artisan::call('messages:dispatch');

        $this->assertSame(1, $this->messageRequestCount());
        $this->assertSame(1, Message::query()->where('status', MessageStatus::Sent->value)->count());
        $this->assertSame(1, Message::query()->where('status', MessageStatus::Queued->value)->count());

        // Still inside the same 24 hours: nothing more goes out.
        Artisan::call('messages:dispatch');
        $this->assertSame(1, $this->messageRequestCount());

        // A day later the second message goes out.
        $this->travelTo(CarbonImmutable::parse(self::SEND_AT, 'Asia/Baku')->addHours(25));
        Artisan::call('messages:dispatch');
        $this->assertSame(2, $this->messageRequestCount());
    }

    public function test_a_network_error_after_the_request_left_is_not_sent_again(): void
    {
        $this->connectWhatsApp();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException(
            'cURL error 28: Operation timed out after 20000 milliseconds with 0 bytes received'
        ));
        $this->customer();
        $this->launchRun();

        Artisan::call('messages:dispatch');

        $message = Message::sole();
        $this->assertSame(MessageStatus::Unknown, $message->status);
        $this->assertSame(SendFailure::Unknown, $message->error_group);
        $this->assertNull($message->provider_message_id);
    }

    /** Activates the campaign, plans it and starts the run at its send time. */
    private function launchRun(): CampaignRun
    {
        $campaign = $this->campaign();
        $campaign->forceFill(['status' => CampaignStatus::Active])->save();

        Artisan::call('campaigns:plan');
        $this->travelTo(CarbonImmutable::parse(self::SEND_AT, 'Asia/Baku')->addMinute());
        Artisan::call('campaigns:launch-due');

        return $campaign->runs()->sole()->refresh();
    }
}
