<?php

namespace Tests\Feature\Messaging;

use App\Enums\CampaignStatus;
use App\Enums\MessageStatus;
use App\Enums\TemplateStatus;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WhatsAppSettings;
use App\Services\Messaging\DisabledGateway;
use App\Services\Messaging\Gateway;
use App\Services\Messaging\WhatsAppCloudGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\Support\MessagingTestCase;

/**
 * Life without the integration, and connecting it: while WhatsApp is not
 * connected the panel works, campaigns can be prepared and planned, no
 * request is made and nothing is marked as sent. Test messages only ever go
 * to a saved test number.
 */
class IntegrationStateTest extends MessagingTestCase
{
    use RefreshDatabase;

    public function test_without_the_integration_the_gateway_sends_nothing(): void
    {
        $this->assertInstanceOf(DisabledGateway::class, app(Gateway::class));
        $this->assertFalse(app(Gateway::class)->isReady());

        $outcome = app(Gateway::class)->send(['to' => '994501234567']);
        $this->assertFalse($outcome->isAccepted());
        $this->assertSame('not_sent', $outcome->type);
    }

    public function test_the_scheduler_only_sends_once_the_integration_is_switched_on(): void
    {
        $settings = $this->connectWhatsApp(['is_enabled' => false]);
        $this->assertInstanceOf(DisabledGateway::class, app(Gateway::class));

        $settings->forceFill(['is_enabled' => true])->save();
        app()->forgetInstance(Gateway::class);

        $this->assertInstanceOf(WhatsAppCloudGateway::class, app(Gateway::class));

        // A suspension (Meta refused the account) stops it again.
        $settings->forceFill(['suspended_at' => now(), 'suspended_reason' => '190'])->save();
        $this->assertInstanceOf(DisabledGateway::class, app(Gateway::class));
    }

    public function test_a_whole_cron_minute_without_the_integration_touches_nothing(): void
    {
        $this->customer();
        $campaign = $this->campaign();
        $campaign->forceFill(['status' => CampaignStatus::Active])->save();

        foreach (['campaigns:plan', 'campaigns:launch-due', 'reminders:plan', 'messages:dispatch', 'messages:expire'] as $command) {
            $this->assertSame(0, Artisan::call($command), $command . ' uğursuz oldu');
        }

        // Planned, but nothing sent and nothing recorded as sent.
        $this->assertSame(1, $campaign->runs()->count());
        $this->assertSame(0, Message::query()->count());
        $this->assertSame(0, \App\Models\MessageStatusEvent::query()->count());
    }

    public function test_a_test_message_needs_a_connected_integration_and_a_saved_test_number(): void
    {
        $owner = $this->admin();
        $campaign = $this->campaign();

        // Not connected.
        $this->actingAs($owner, 'admin')
            ->from("/admin/campaigns/{$campaign->id}")
            ->post("/admin/campaigns/{$campaign->id}/test", ['to' => '+994555555555'])
            ->assertRedirect("/admin/campaigns/{$campaign->id}")
            ->assertSessionHasErrors('to');

        $this->connectWhatsApp();
        $this->fakeAccepted('wamid.TEST');

        // A number that is not on the test list is refused.
        $this->actingAs($owner, 'admin')
            ->from("/admin/campaigns/{$campaign->id}")
            ->post("/admin/campaigns/{$campaign->id}/test", ['to' => '+994501234567'])
            ->assertSessionHasErrors('to');

        $this->assertSame(0, Message::query()->count());

        $this->actingAs($owner, 'admin')
            ->post("/admin/campaigns/{$campaign->id}/test", ['to' => '+994555555555'])
            ->assertRedirect("/admin/campaigns/{$campaign->id}")
            ->assertSessionHas('status');

        $message = Message::query()->sole();
        $this->assertTrue((bool) $message->is_test);
        $this->assertSame(MessageStatus::Sent, $message->status);
        $this->assertSame($owner->id, $message->created_by_admin_id);
        $this->assertNull($message->customer_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'message.test_sent']);

        // Test messages stay out of the campaign's numbers.
        $this->assertSame(0, $campaign->runs()->count());
    }

    public function test_the_connection_check_writes_what_meta_answered_and_unlocks_sending(): void
    {
        $owner = $this->admin();
        $settings = $this->connectWhatsApp(['is_enabled' => false, 'last_check_ok' => null, 'last_checked_at' => null]);

        Http::fake([
            'graph.facebook.com/*/100000000000001*' => Http::response([
                'display_phone_number' => '+994 12 345 67 89',
                'verified_name' => 'Afrodit’s Bouquet',
                'quality_rating' => 'GREEN',
            ], 200),
            'graph.facebook.com/*' => Http::response(['id' => '200000000000002', 'name' => 'Afrodit'], 200),
        ]);

        $this->actingAs($owner, 'admin')->post('/admin/whatsapp/check')->assertRedirect('/admin/whatsapp');

        $settings->refresh();
        $this->assertTrue((bool) $settings->last_check_ok);
        $this->assertSame('Afrodit’s Bouquet', $settings->verified_name);
        $this->assertSame('GREEN', $settings->quality_rating);
        $this->assertFalse($settings->isReady(), 'yoxlama uğurlu olsa da göndəriş hələ söndürülüdür');

        $this->actingAs($owner, 'admin')->post('/admin/whatsapp/toggle', ['enable' => '1'])->assertRedirect('/admin/whatsapp');

        $this->assertTrue(WhatsAppSettings::query()->sole()->isReady());
    }

    public function test_a_failed_check_is_written_with_metas_reason_and_keeps_sending_off(): void
    {
        $owner = $this->admin();
        $this->connectWhatsApp(['is_enabled' => false, 'last_check_ok' => null]);

        Http::fake(['graph.facebook.com/*' => Http::response([
            'error' => ['code' => 190, 'message' => 'Invalid OAuth access token'],
        ], 401)]);

        $this->actingAs($owner, 'admin')->post('/admin/whatsapp/check')->assertRedirect('/admin/whatsapp');

        $settings = WhatsAppSettings::query()->sole();
        $this->assertFalse((bool) $settings->last_check_ok);
        $this->assertStringContainsString('190', (string) $settings->last_check_error);
        $this->assertSame('check_failed', $settings->state());

        $this->actingAs($owner, 'admin')->get('/admin/whatsapp')->assertOk()->assertSee('Bağlantı xətası');
    }

    public function test_a_template_sent_to_meta_waits_for_the_review_and_cannot_be_used_yet(): void
    {
        $owner = $this->admin();
        $this->connectWhatsApp();
        $template = $this->campaignTemplate(['status' => TemplateStatus::Draft]);

        Http::fake(['graph.facebook.com/*/message_templates' => Http::response([
            'id' => '900000000000009',
            'status' => 'PENDING',
            'category' => 'MARKETING',
        ], 200)]);

        $this->actingAs($owner, 'admin')
            ->post("/admin/templates/{$template->id}/submit")
            ->assertRedirect("/admin/templates/{$template->id}/edit")
            ->assertSessionHas('status');

        $template->refresh();
        $this->assertSame(TemplateStatus::Pending, $template->status);
        $this->assertSame('900000000000009', $template->meta_template_id);
        $this->assertNotNull($template->submitted_at);
        $this->assertFalse($template->isUsable());
    }

    public function test_the_templates_in_whatsapp_manager_can_be_pulled_in(): void
    {
        $owner = $this->admin();
        $this->connectWhatsApp();

        Http::fake(['graph.facebook.com/*/message_templates*' => Http::response([
            'data' => [[
                'id' => '900000000000010',
                'name' => 'novruz_tebrik',
                'language' => 'az',
                'status' => 'APPROVED',
                'category' => 'MARKETING',
                'components' => [
                    ['type' => 'BODY', 'text' => 'Salam {{1}}, Novruz bayramınız mübarək!'],
                ],
            ]],
        ], 200)]);

        $this->actingAs($owner, 'admin')->post('/admin/templates/sync')->assertRedirect('/admin/templates');

        $template = MessageTemplate::query()->sole();
        $this->assertSame('novruz_tebrik', $template->name);
        $this->assertSame(TemplateStatus::Approved, $template->status);
        // Pulled in without variable sources: it may not be used until an
        // administrator says where {{1}} comes from.
        $this->assertFalse($template->hasAllSources());
    }

    public function test_disconnecting_removes_the_credentials_and_stops_sending(): void
    {
        $owner = $this->admin();
        $this->connectWhatsApp();

        $this->actingAs($owner, 'admin')->post('/admin/whatsapp/disconnect')->assertRedirect('/admin/whatsapp');

        $settings = WhatsAppSettings::query()->sole();
        $this->assertFalse($settings->is_enabled);
        $this->assertNull($settings->secret('access_token'));
        $this->assertFalse($settings->isReady());
        $this->assertSame('not_configured', $settings->state());
        $this->assertDatabaseHas('audit_logs', ['action' => 'whatsapp.disconnected']);
    }
}
