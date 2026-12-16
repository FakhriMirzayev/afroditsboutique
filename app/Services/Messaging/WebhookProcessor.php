<?php

namespace App\Services\Messaging;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Models\Customer;
use App\Models\MessageTemplate;
use App\Services\AuditActor;
use App\Services\AuditLogger;
use App\Services\Crm\ConsentService;
use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Processes one webhook request from Meta (already signature-checked):
 *
 *  - statuses of our messages → StatusUpdater
 *  - a customer writing STOP / DAYAN, or tapping the template's
 *    "stop promotions" button → consent withdrawn, with proof
 *  - user_preferences "stop" (marketing turned off in WhatsApp) → marketing
 *    consent withdrawn; "resume" is recorded but does not restore consent
 *  - template review results → TemplateSync
 */
final class WebhookProcessor
{
    public function __construct(
        private readonly StatusUpdater $statuses,
        private readonly ConsentService $consents,
        private readonly TemplateSync $templates,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{unmatched: int}
     */
    public function process(array $payload): array
    {
        $unmatched = 0;

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $field = (string) ($change['field'] ?? '');
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];

                if ($field === 'messages') {
                    foreach ((array) ($value['statuses'] ?? []) as $status) {
                        if (is_array($status) && ! $this->statuses->apply($status)) {
                            $unmatched++;
                        }
                    }

                    foreach ((array) ($value['messages'] ?? []) as $message) {
                        if (is_array($message)) {
                            $this->inbound($message);
                        }
                    }
                } elseif ($field === 'user_preferences') {
                    foreach ((array) ($value['user_preferences'] ?? []) as $preference) {
                        if (is_array($preference)) {
                            $this->preference($preference);
                        }
                    }
                } elseif ($field === 'message_template_status_update') {
                    $this->templates->applyStatusUpdate($value);
                }
            }
        }

        return ['unmatched' => $unmatched];
    }

    /** @param array<string, mixed> $message an incoming WhatsApp message */
    private function inbound(array $message): void
    {
        $type = (string) ($message['type'] ?? '');

        if ($type === 'button') {
            $payload = (string) ($message['button']['payload'] ?? '');
            $text = (string) ($message['button']['text'] ?? '');

            if ($payload === TemplateRenderer::OPT_OUT_PAYLOAD || $this->isOptOutButton($text)) {
                $this->withdraw((string) ($message['from'] ?? ''), [ConsentPurpose::Marketing], ConsentSource::WhatsAppButton, 'WhatsApp: «' . mb_substr($text, 0, 60) . '» düyməsi');
            }

            return;
        }

        if ($type === 'text') {
            $body = (string) ($message['text']['body'] ?? '');
            $word = mb_strtolower(trim($body, " \t\n\r\0\x0B.!"));

            if (in_array($word, array_map('mb_strtolower', (array) config('messaging.stop_words', [])), true)) {
                // STOP means no more automatic messages at all.
                $this->withdraw((string) ($message['from'] ?? ''), [ConsentPurpose::Marketing, ConsentPurpose::EventReminders], ConsentSource::WhatsAppStop, 'WhatsApp mesajı: «' . mb_substr(trim($body), 0, 60) . '»');
            }
        }
    }

    /** @param array<string, mixed> $preference */
    private function preference(array $preference): void
    {
        if (($preference['category'] ?? null) !== 'marketing_messages') {
            return;
        }

        $value = strtolower((string) ($preference['value'] ?? ''));
        $detail = is_string($preference['detail'] ?? null) ? $preference['detail'] : null;

        if ($value === 'stop') {
            $this->withdraw((string) ($preference['wa_id'] ?? ''), [ConsentPurpose::Marketing], ConsentSource::WhatsAppPreferences, 'WhatsApp ayarları' . ($detail ? ': ' . $detail : ''));
        } elseif ($value === 'resume') {
            // Recorded only: a new consent needs the checkout box or an admin's note.
            foreach ($this->customers((string) ($preference['wa_id'] ?? '')) as $customer) {
                $this->audit->record('whatsapp.marketing_resumed', $customer, $customer, metadata: ['detail' => $detail], actor: AuditActor::provider());
            }
        }
    }

    /** @param list<ConsentPurpose> $purposes */
    private function withdraw(string $waId, array $purposes, ConsentSource $source, string $note): void
    {
        foreach ($this->customers($waId) as $customer) {
            DB::transaction(function () use ($customer, $purposes, $source, $note) {
                foreach ($purposes as $purpose) {
                    $this->consents->revoke($customer, $purpose, Channel::WhatsApp, $source, $note, null, AuditActor::provider());
                }
            });
        }
    }

    /** Customers whose WhatsApp number is this wa_id. @return Collection<int, Customer> */
    private function customers(string $waId): Collection
    {
        $number = PhoneNumber::tryParse($waId);

        if (! $number) {
            return collect();
        }

        return Customer::query()
            ->where(fn ($query) => $query
                ->where('whatsapp_e164', $number->e164())
                ->orWhere(fn ($query) => $query->whereNull('whatsapp_e164')->where('phone_e164', $number->e164())))
            ->get();
    }

    private function isOptOutButton(string $text): bool
    {
        $text = mb_strtolower(trim($text));

        if ($text === '') {
            return false;
        }

        return MessageTemplate::query()->get(['buttons'])->contains(function (MessageTemplate $template) use ($text) {
            $button = $template->optOutButton();

            return $button && mb_strtolower(trim($button['text'])) === $text;
        });
    }
}
