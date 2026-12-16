<?php

namespace Tests\Feature\Messaging;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\MessageStatus;
use App\Enums\TemplateStatus;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WhatsAppWebhookCall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\MessagingTestCase;

/**
 * Meta's webhook: the subscription check, the signature, message statuses,
 * a customer who writes STOP and the template review results. Without a
 * valid X-Hub-Signature-256 nothing is processed.
 */
class WebhookTest extends MessagingTestCase
{
    use RefreshDatabase;

    private function hook(array $payload, ?string $signature = null)
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);

        return $this->call(
            'POST',
            '/api/webhooks/whatsapp',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $signature ?? $this->signature($body)],
            $body,
        );
    }

    /** @return array<string, mixed> one entry of value.statuses */
    private function statusPayload(string $wamid, string $status, array $errors = []): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '200000000000002',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'statuses' => [array_filter([
                            'id' => $wamid,
                            'status' => $status,
                            'timestamp' => (string) now()->timestamp,
                            'recipient_id' => '994501234567',
                            'errors' => $errors ?: null,
                        ])],
                    ],
                ]],
            ]],
        ];
    }

    private function sentMessage(string $wamid = 'wamid.ABC123'): Message
    {
        $customer = $this->customer();
        $template = $this->campaignTemplate();

        return Message::create([
            'customer_id' => $customer->getKey(),
            'purpose' => ConsentPurpose::Marketing,
            'message_template_id' => $template->getKey(),
            'to_e164' => $customer->phone_e164,
            'payload' => ['to' => '994501234567'],
            'status' => MessageStatus::Sent,
            'provider_message_id' => $wamid,
            'sent_at' => now(),
            'attempts' => 1,
            'idempotency_key' => 'test:' . $wamid,
        ]);
    }

    public function test_the_subscription_check_answers_only_with_the_right_verify_token(): void
    {
        $this->connectWhatsApp();

        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=test-verify-token-value&hub_challenge=12345')
            ->assertOk()
            ->assertSee('12345');

        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=12345')
            ->assertForbidden();
    }

    public function test_a_request_without_a_valid_signature_changes_nothing_and_is_logged(): void
    {
        $this->connectWhatsApp();
        $message = $this->sentMessage();

        $this->hook($this->statusPayload('wamid.ABC123', 'delivered'), 'sha256=deadbeef')
            ->assertForbidden();

        $this->assertSame(MessageStatus::Sent, $message->fresh()->status);

        $call = WhatsAppWebhookCall::sole();
        $this->assertFalse((bool) $call->signature_valid);
        $this->assertSame('İmza yanlışdır', $call->error);
        $this->assertSame(0, \App\Models\MessageStatusEvent::query()->count());
    }

    public function test_delivered_and_read_are_recorded_and_the_status_only_moves_forward(): void
    {
        $this->connectWhatsApp();
        $message = $this->sentMessage();

        $this->hook($this->statusPayload('wamid.ABC123', 'delivered'))->assertOk();
        $this->assertSame(MessageStatus::Delivered, $message->fresh()->status);

        $this->hook($this->statusPayload('wamid.ABC123', 'read'))->assertOk();
        $this->assertSame(MessageStatus::Read, $message->fresh()->status);

        // A late "delivered" does not turn a read message back.
        $this->hook($this->statusPayload('wamid.ABC123', 'delivered'))->assertOk();
        $this->assertSame(MessageStatus::Read, $message->fresh()->status);

        $this->assertSame(3, $message->statusEvents()->count());
        $this->assertNotNull($message->fresh()->delivered_at);
        $this->assertNotNull($message->fresh()->read_at);
    }

    public function test_a_failure_reported_by_meta_withdraws_the_consent_when_the_recipient_stopped_marketing(): void
    {
        $this->connectWhatsApp();
        $message = $this->sentMessage();

        $this->hook($this->statusPayload('wamid.ABC123', 'failed', [[
            'code' => 131050,
            'title' => 'Unable to deliver message',
            'error_data' => ['details' => 'This person has opted out of marketing messages'],
        ]]))->assertOk();

        $message->refresh();
        $this->assertSame(MessageStatus::Failed, $message->status);
        $this->assertSame('131050', $message->error_code);
        $this->assertFalse($message->customer->fresh()->hasConsent(ConsentPurpose::Marketing, Channel::WhatsApp));
    }

    public function test_a_status_for_a_message_we_do_not_know_yet_is_kept_and_applied_later(): void
    {
        $this->connectWhatsApp();

        // Meta's status arrives before the answer of the send was saved.
        $this->hook($this->statusPayload('wamid.LATE1', 'delivered'))->assertOk();

        $call = WhatsAppWebhookCall::sole();
        $this->assertTrue((bool) $call->needs_retry);

        $message = $this->sentMessage('wamid.LATE1');

        Artisan::call('messages:expire');

        $this->assertSame(MessageStatus::Delivered, $message->fresh()->status);
        $this->assertFalse((bool) WhatsAppWebhookCall::sole()->needs_retry);
    }

    public function test_a_customer_who_writes_stop_loses_the_automatic_messages(): void
    {
        $this->connectWhatsApp();
        $customer = $this->customer([], [ConsentPurpose::Marketing, ConsentPurpose::EventReminders]);

        $this->hook([
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messages' => [[
                            'from' => '994501234567',
                            'id' => 'wamid.IN1',
                            'type' => 'text',
                            'text' => ['body' => 'STOP'],
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();

        $customer->refresh();
        $this->assertFalse($customer->hasConsent(ConsentPurpose::Marketing, Channel::WhatsApp));
        $this->assertFalse($customer->hasConsent(ConsentPurpose::EventReminders, Channel::WhatsApp));
        $this->assertDatabaseHas('consent_events', ['customer_id' => $customer->id, 'source' => 'whatsapp_stop']);
    }

    public function test_marketing_switched_off_in_whatsapp_withdraws_marketing_only_and_resume_does_not_restore_it(): void
    {
        $this->connectWhatsApp();
        $customer = $this->customer([], [ConsentPurpose::Marketing, ConsentPurpose::EventReminders]);

        $preference = fn (string $value) => [
            'entry' => [[
                'changes' => [[
                    'field' => 'user_preferences',
                    'value' => [
                        'user_preferences' => [[
                            'wa_id' => '994501234567',
                            'detail' => 'User requested to ' . $value,
                            'category' => 'marketing_messages',
                            'value' => $value,
                            'timestamp' => (string) now()->timestamp,
                        ]],
                    ],
                ]],
            ]],
        ];

        $this->hook($preference('stop'))->assertOk();

        $customer->refresh();
        $this->assertFalse($customer->hasConsent(ConsentPurpose::Marketing, Channel::WhatsApp));
        $this->assertTrue($customer->hasConsent(ConsentPurpose::EventReminders, Channel::WhatsApp));

        // "resume" is recorded, but a new consent needs the checkout box or an admin.
        $this->hook($preference('resume'))->assertOk();

        $this->assertFalse($customer->fresh()->hasConsent(ConsentPurpose::Marketing, Channel::WhatsApp));
        $this->assertDatabaseHas('audit_logs', ['action' => 'whatsapp.marketing_resumed', 'customer_id' => $customer->id]);
    }

    public function test_meta_s_template_review_result_is_written_to_the_template(): void
    {
        $this->connectWhatsApp();
        $template = $this->campaignTemplate([
            'status' => TemplateStatus::Pending,
            'meta_template_id' => '555000111',
            'submitted_at' => now(),
        ]);

        $this->hook([
            'entry' => [[
                'changes' => [[
                    'field' => 'message_template_status_update',
                    'value' => [
                        'event' => 'REJECTED',
                        'message_template_id' => '555000111',
                        'message_template_name' => $template->name,
                        'message_template_language' => 'az',
                        'reason' => 'INVALID_FORMAT',
                    ],
                ]],
            ]],
        ])->assertOk();

        $template->refresh();
        $this->assertSame(TemplateStatus::Rejected, $template->status);
        $this->assertSame('INVALID_FORMAT', $template->rejection_reason);
        $this->assertFalse($template->isUsable());
    }

    public function test_the_opt_out_button_of_a_campaign_message_withdraws_the_marketing_consent(): void
    {
        $this->connectWhatsApp();
        $customer = $this->customer();
        MessageTemplate::query()->delete();
        $this->campaignTemplate([
            'buttons' => [['type' => 'opt_out', 'text' => 'Reklamları dayandır']],
        ]);

        $this->hook([
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messages' => [[
                            'from' => '994501234567',
                            'id' => 'wamid.IN2',
                            'type' => 'button',
                            'button' => ['payload' => 'OPT_OUT', 'text' => 'Reklamları dayandır'],
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();

        $this->assertFalse($customer->fresh()->hasConsent(ConsentPurpose::Marketing, Channel::WhatsApp));
        $this->assertDatabaseHas('consent_events', ['customer_id' => $customer->id, 'source' => 'whatsapp_button']);
    }
}
