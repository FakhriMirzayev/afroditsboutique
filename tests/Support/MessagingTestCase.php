<?php

namespace Tests\Support;

use App\Enums\AdminRole;
use App\Enums\AudienceType;
use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\HolidayDateType;
use App\Enums\TemplateCategory;
use App\Enums\TemplateHeader;
use App\Enums\TemplatePurpose;
use App\Enums\TemplateStatus;
use App\Models\Admin;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Holiday;
use App\Models\MessageTemplate;
use App\Models\WhatsAppSettings;
use App\Services\Crm\ConsentService;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Shared ground for the WhatsApp tests: admins, customers with consents,
 * approved templates, holidays, campaigns and a connected integration.
 *
 * Everything is created inside the in-memory test database of one test and
 * every Graph API call is faked - no request ever leaves the test, and no
 * row of any kind is written to a real database.
 */
abstract class MessagingTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-10-13 09:00:00', 'Asia/Baku'));
        $this->seed(ReferenceDataSeeder::class);
        Http::preventStrayRequests();
    }

    protected function admin(AdminRole $role = AdminRole::Owner, string $email = 'owner@example.test'): Admin
    {
        return Admin::create([
            'name' => 'Test ' . $role->value,
            'email' => $email,
            'password' => Hash::make('correct-horse-2026'),
            'role' => $role,
        ]);
    }

    /** A customer, with the consents the tests need granted with proof. */
    protected function customer(array $attributes = [], array $consents = [ConsentPurpose::Marketing]): Customer
    {
        $customer = Customer::create(array_merge([
            'phone_e164' => '+994501234567',
            'full_name' => 'Aysel Məmmədova',
            'source' => 'admin',
        ], $attributes));

        foreach ($consents as $purpose) {
            app(ConsentService::class)->grant(
                $customer,
                $purpose,
                Channel::WhatsApp,
                ConsentSource::Checkout,
                'Test: razılıq qeydi',
            );
        }

        return $customer;
    }

    /** An approved campaign template: "{{1}}, {{2}} münasibətilə ...". */
    protected function campaignTemplate(array $attributes = []): MessageTemplate
    {
        return MessageTemplate::create(array_merge([
            'name' => 'bayram_tebrik',
            'language' => 'az',
            'category' => TemplateCategory::Marketing,
            'purpose' => TemplatePurpose::Campaign,
            'status' => TemplateStatus::Approved,
            'header_type' => TemplateHeader::None,
            'body' => '{{1}}, {{2}} münasibətilə {{3}}',
            'variables' => [
                '1' => ['source' => 'customer_name', 'example' => 'Aysel', 'fallback' => 'Hörmətli müştəri'],
                '2' => ['source' => 'holiday_name', 'example' => '8 Mart'],
                '3' => ['source' => 'campaign_text', 'example' => 'buketlərə 15% endirim'],
            ],
        ], $attributes));
    }

    protected function reminderTemplate(array $attributes = []): MessageTemplate
    {
        return MessageTemplate::create(array_merge([
            'name' => 'xususi_gun_xatirlatma',
            'language' => 'az',
            'category' => TemplateCategory::Marketing,
            'purpose' => TemplatePurpose::Reminder,
            'status' => TemplateStatus::Approved,
            'header_type' => TemplateHeader::None,
            'body' => '{{1}}, {{2}} {{3}}',
            'variables' => [
                '1' => ['source' => 'customer_name', 'example' => 'Aysel', 'fallback' => 'Hörmətli müştəri'],
                '2' => ['source' => 'event_name', 'example' => 'Ad günü', 'fallback' => 'Xüsusi gün'],
                '3' => ['source' => 'days_left', 'example' => '3 gün sonra'],
            ],
        ], $attributes));
    }

    protected function holiday(array $attributes = []): Holiday
    {
        return Holiday::create(array_merge([
            'name' => '8 Mart — Beynəlxalq Qadınlar Günü',
            'date_type' => HolidayDateType::Fixed,
            'month' => 3,
            'day' => 8,
            'is_active' => true,
        ], $attributes));
    }

    protected function campaign(array $attributes = []): Campaign
    {
        return Campaign::create(array_merge([
            'name' => '8 Mart kampaniyası',
            'holiday_id' => $attributes['holiday_id'] ?? $this->holiday()->getKey(),
            'message_template_id' => $attributes['message_template_id']
                ?? MessageTemplate::query()->forPurpose(TemplatePurpose::Campaign)->value('id')
                ?? $this->campaignTemplate()->getKey(),
            'variables' => ['3' => 'buketlərə 15% endirim'],
            'days_before' => 2,
            'send_time' => '10:00',
            'repeats_yearly' => true,
            'audience_type' => AudienceType::AllMarketing,
        ], $attributes));
    }

    /** The integration as it is once the owner connected and checked it. */
    protected function connectWhatsApp(array $attributes = []): WhatsAppSettings
    {
        $settings = WhatsAppSettings::create(array_merge([
            'is_enabled' => true,
            'phone_number_id' => '100000000000001',
            'waba_id' => '200000000000002',
            'app_id' => '300000000000003',
            'access_token' => 'test-access-token-value',
            'app_secret' => 'test-app-secret-value',
            'verify_token' => 'test-verify-token-value',
            'rate_per_minute' => 60,
            'daily_limit' => 250,
            'marketing_gap_days' => 3,
            'test_numbers' => ['+994555555555'],
            'last_checked_at' => now(),
            'last_check_ok' => true,
        ], $attributes));

        app()->forgetInstance(\App\Services\Messaging\Gateway::class);

        return $settings;
    }

    /** Meta accepts every message and returns a wamid. */
    protected function fakeAccepted(string $wamid = 'wamid.TEST1'): void
    {
        Http::fake([
            'graph.facebook.com/*/messages' => Http::sequence()
                ->pushResponse(Http::response(['messages' => [['id' => $wamid]]], 200))
                ->whenEmpty(Http::response(['messages' => [['id' => $wamid . '-x']]], 200)),
            'graph.facebook.com/*' => Http::response(['id' => 'media-1'], 200),
        ]);
    }

    /** Meta refuses every message with this error code. */
    protected function fakeRejected(int $code, string $message = 'Refused', int $status = 400): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['code' => $code, 'message' => $message, 'type' => 'OAuthException'],
            ], $status),
        ]);
    }

    /** The body of the n-th message request Meta received. */
    protected function sentPayload(int $index = 0): array
    {
        $requests = $this->messageRequests();

        /** @var Request $request */
        $request = $requests[$index][0];

        return $request->data();
    }

    /** How many message requests Meta received. */
    protected function messageRequestCount(): int
    {
        return count($this->messageRequests());
    }

    /** @return list<array{0: Request, 1: mixed}> */
    protected function messageRequests(): array
    {
        return collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/messages'))
            ->values()
            ->all();
    }

    /** Meta's signature header for a webhook body. */
    protected function signature(string $body, ?string $secret = null): string
    {
        return 'sha256=' . hash_hmac('sha256', $body, $secret ?? 'test-app-secret-value');
    }
}
