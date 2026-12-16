<?php

namespace Tests\Feature\Campaigns;

use App\Enums\AdminRole;
use App\Enums\CampaignStatus;
use App\Enums\TemplateStatus;
use App\Models\Campaign;
use App\Models\Holiday;
use App\Models\Message;
use App\Models\ReminderRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MessagingTestCase;

/**
 * The admin screens of the module: campaigns, holidays, templates, the
 * WhatsApp integration and the reminder rules - who may open them, what the
 * empty pages say, and what a campaign may not be activated with.
 */
class CampaignScreensTest extends MessagingTestCase
{
    use RefreshDatabase;

    public function test_the_empty_pages_explain_what_to_do_and_create_nothing(): void
    {
        $owner = $this->admin();

        $this->actingAs($owner, 'admin')->get('/admin/campaigns')->assertOk()->assertSee('kampaniya');
        $this->actingAs($owner, 'admin')->get('/admin/holidays')->assertOk()->assertSee('Bayram');
        $this->actingAs($owner, 'admin')->get('/admin/templates')->assertOk()->assertSee('Şablon');
        $this->actingAs($owner, 'admin')->get('/admin/reminders')->assertOk();
        $this->actingAs($owner, 'admin')->get('/admin/whatsapp')->assertOk()->assertSee('Qoşulmayıb');

        // Opening the pages never writes a campaign, holiday or message.
        $this->assertSame(0, Campaign::query()->count());
        $this->assertSame(0, Holiday::query()->count());
        $this->assertSame(0, Message::query()->count());
        $this->assertSame(0, ReminderRule::query()->count());
        $this->assertSame(0, \App\Models\MessageTemplate::query()->count());
    }

    public function test_the_suggested_holidays_are_only_added_when_the_admin_asks_and_start_switched_off(): void
    {
        $owner = $this->admin();

        $this->actingAs($owner, 'admin')->get('/admin/holidays')->assertOk()->assertSee('8 Mart');
        $this->assertSame(0, Holiday::query()->count());

        $this->actingAs($owner, 'admin')->post('/admin/holidays/suggestions/womens_day')->assertRedirect();

        $holiday = Holiday::query()->sole();
        $this->assertFalse($holiday->is_active);
        $this->assertSame(3, $holiday->month);
        $this->assertSame(8, $holiday->day);

        // Adding it twice changes nothing.
        $this->actingAs($owner, 'admin')->post('/admin/holidays/suggestions/womens_day')->assertRedirect();
        $this->assertSame(1, Holiday::query()->count());
    }

    public function test_a_campaign_cannot_be_activated_before_it_is_ready(): void
    {
        $owner = $this->admin();
        $campaign = $this->campaign([
            'message_template_id' => $this->campaignTemplate(['status' => TemplateStatus::Pending])->getKey(),
        ]);

        $this->actingAs($owner, 'admin')
            ->post("/admin/campaigns/{$campaign->id}/activate")
            ->assertRedirect("/admin/campaigns/{$campaign->id}")
            ->assertSessionHas('error');

        $this->assertSame(CampaignStatus::Draft, $campaign->fresh()->status);

        $this->actingAs($owner, 'admin')
            ->get("/admin/campaigns/{$campaign->id}")
            ->assertOk()
            ->assertSee('təsdiqlənməyib', false);
    }

    public function test_an_approved_template_lets_the_campaign_be_activated_and_the_page_warns_that_whatsapp_is_not_connected(): void
    {
        $owner = $this->admin();
        $campaign = $this->campaign();

        $this->actingAs($owner, 'admin')
            ->post("/admin/campaigns/{$campaign->id}/activate")
            ->assertRedirect("/admin/campaigns/{$campaign->id}")
            ->assertSessionHas('status');

        $campaign->refresh();
        $this->assertSame(CampaignStatus::Active, $campaign->status);
        $this->assertSame($owner->id, $campaign->activated_by_admin_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.activated']);

        $this->actingAs($owner, 'admin')
            ->get("/admin/campaigns/{$campaign->id}")
            ->assertOk()
            ->assertSee('WhatsApp inteqrasiyası aktiv deyil', false)
            // The planned run is shown with its date.
            ->assertSee('8 mart');

        $this->assertSame(1, $campaign->runs()->count());
        $this->assertSame(0, Message::query()->count());
    }

    public function test_a_manager_prepares_drafts_but_does_not_activate_or_send(): void
    {
        $manager = $this->admin(AdminRole::Manager, 'manager@example.test');
        $campaign = $this->campaign();

        $this->actingAs($manager, 'admin')->get('/admin/campaigns')->assertOk();
        $this->actingAs($manager, 'admin')->get('/admin/campaigns/create')->assertOk();
        $this->actingAs($manager, 'admin')->get("/admin/campaigns/{$campaign->id}/edit")->assertOk();

        $this->actingAs($manager, 'admin')->post("/admin/campaigns/{$campaign->id}/activate")->assertForbidden();
        $this->actingAs($manager, 'admin')->delete("/admin/campaigns/{$campaign->id}")->assertForbidden();
        $this->actingAs($manager, 'admin')->post("/admin/campaigns/{$campaign->id}/test", ['to' => '+994555555555'])->assertForbidden();

        // Templates, reminder rules and the integration are not a manager's.
        $this->actingAs($manager, 'admin')->get('/admin/templates')->assertForbidden();
        $this->actingAs($manager, 'admin')->get('/admin/reminders')->assertForbidden();
        $this->actingAs($manager, 'admin')->get('/admin/whatsapp')->assertForbidden();

        $this->assertSame(CampaignStatus::Draft, $campaign->fresh()->status);
    }

    public function test_an_operator_sees_none_of_it(): void
    {
        $receptionist = $this->admin(AdminRole::Receptionist, 'operator@example.test');
        $campaign = $this->campaign();

        foreach (['/admin/campaigns', '/admin/holidays', '/admin/templates', '/admin/reminders', '/admin/whatsapp', "/admin/campaigns/{$campaign->id}"] as $url) {
            $this->actingAs($receptionist, 'admin')->get($url)->assertForbidden();
        }

        $this->actingAs($receptionist, 'admin')->get('/admin/dashboard')->assertOk();
    }

    public function test_a_manager_cannot_change_an_active_campaign(): void
    {
        $owner = $this->admin();
        $manager = $this->admin(AdminRole::Manager, 'manager@example.test');
        $campaign = $this->campaign();

        $this->actingAs($owner, 'admin')->post("/admin/campaigns/{$campaign->id}/activate")->assertRedirect();

        $this->actingAs($manager, 'admin')
            ->get("/admin/campaigns/{$campaign->id}/edit")
            ->assertRedirect("/admin/campaigns/{$campaign->id}")
            ->assertSessionHas('error');
    }

    public function test_a_campaign_is_created_from_the_form_as_a_draft(): void
    {
        $owner = $this->admin();
        $holiday = $this->holiday();
        $template = $this->campaignTemplate();

        $this->actingAs($owner, 'admin')
            ->post('/admin/campaigns', [
                'name' => 'Sevgililər günü',
                'holiday_id' => $holiday->id,
                'message_template_id' => $template->id,
                'variables' => [3 => 'qırmızı güllərə 10% endirim'],
                'days_before' => 3,
                'send_time' => '09:30',
                'repeats_yearly' => '1',
                'audience_type' => 'all_marketing',
                'link_url' => 'https://afrodit.test/shop',
            ])
            ->assertRedirect();

        $campaign = Campaign::query()->sole();
        $this->assertSame(CampaignStatus::Draft, $campaign->status);
        $this->assertSame(3, $campaign->days_before);
        $this->assertSame('09:30', $campaign->send_time);
        $this->assertTrue($campaign->repeats_yearly);
        $this->assertSame('qırmızı güllərə 10% endirim', $campaign->variableValue(3));
        // A draft sends nothing and is not planned.
        $this->assertSame(0, $campaign->runs()->count());
    }

    public function test_the_form_refuses_a_broken_time_and_a_date_range_without_dates(): void
    {
        $owner = $this->admin();
        $holiday = $this->holiday();

        $this->actingAs($owner, 'admin')
            ->from('/admin/campaigns/create')
            ->post('/admin/campaigns', [
                'name' => 'Pis kampaniya',
                'holiday_id' => $holiday->id,
                'days_before' => 2,
                'send_time' => '25:99',
                'audience_type' => 'ordered_between',
            ])
            ->assertRedirect('/admin/campaigns/create')
            ->assertSessionHasErrors(['send_time', 'filters.from', 'filters.to']);

        $this->assertSame(0, Campaign::query()->count());
    }

    public function test_a_deleted_campaign_stays_as_history(): void
    {
        $owner = $this->admin();
        $campaign = $this->campaign();

        $this->actingAs($owner, 'admin')->delete("/admin/campaigns/{$campaign->id}")->assertRedirect('/admin/campaigns');

        $this->assertSoftDeleted('campaigns', ['id' => $campaign->id]);

        $this->actingAs($owner, 'admin')->get('/admin/campaigns?tab=archived')->assertOk()->assertSee($campaign->name);
        $this->actingAs($owner, 'admin')->get("/admin/campaigns/{$campaign->id}")->assertOk();
    }

    public function test_a_reminder_rule_cannot_be_switched_on_with_an_unapproved_template(): void
    {
        $owner = $this->admin();
        $template = $this->reminderTemplate(['status' => TemplateStatus::Draft]);

        $this->actingAs($owner, 'admin')
            ->from('/admin/reminders/create')
            ->post('/admin/reminders', [
                'days_before' => 3,
                'send_time' => '10:00',
                'message_template_id' => $template->id,
                'is_active' => '1',
            ])
            ->assertRedirect('/admin/reminders/create')
            ->assertSessionHasErrors('is_active');

        $this->assertSame(0, ReminderRule::query()->count());

        // Switched off it may be prepared in advance.
        $this->actingAs($owner, 'admin')
            ->post('/admin/reminders', [
                'days_before' => 3,
                'send_time' => '10:00',
                'message_template_id' => $template->id,
            ])
            ->assertRedirect('/admin/reminders');

        $this->assertFalse(ReminderRule::query()->sole()->is_active);
    }

    public function test_the_integration_page_never_shows_the_secrets_and_stores_them_encrypted(): void
    {
        $owner = $this->admin();

        $this->actingAs($owner, 'admin')
            ->put('/admin/whatsapp', [
                'phone_number_id' => '100000000000001',
                'waba_id' => '200000000000002',
                'app_id' => '300000000000003',
                'access_token' => 'super-secret-token-1234',
                'app_secret' => 'super-secret-app-5678',
                'rate_per_minute' => 60,
                'daily_limit' => 250,
                'marketing_gap_days' => 3,
                'test_numbers' => "+994 55 555 55 55\n",
            ])
            ->assertRedirect('/admin/whatsapp');

        $settings = \App\Models\WhatsAppSettings::query()->sole();
        $this->assertSame('super-secret-token-1234', $settings->secret('access_token'));
        $this->assertNotSame('super-secret-token-1234', $settings->getRawOriginal('access_token'));
        $this->assertFalse($settings->is_enabled);
        // Not checked yet: nothing may be sent.
        $this->assertFalse($settings->isReady());
        $this->assertSame('unchecked', $settings->state());

        $this->actingAs($owner, 'admin')
            ->get('/admin/whatsapp')
            ->assertOk()
            ->assertDontSee('super-secret-token-1234')
            ->assertDontSee('super-secret-app-5678')
            ->assertSee('•••• 1234');

        // Switching sending on needs a successful connection check first.
        $this->actingAs($owner, 'admin')
            ->post('/admin/whatsapp/toggle', ['enable' => '1'])
            ->assertRedirect('/admin/whatsapp')
            ->assertSessionHas('error');

        $this->assertFalse(\App\Models\WhatsAppSettings::query()->sole()->is_enabled);
    }
}
