<?php

namespace App\Services\Messaging;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentStatus;
use App\Enums\CustomerStatus;
use App\Enums\MessageStatus;
use App\Models\Customer;
use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one place that decides whether a customer may get a WhatsApp message.
 * It is applied twice: when an audience is built (eligibleCustomers) and
 * again right before each message is sent (denialReason), so a consent
 * withdrawn in between always wins.
 *
 * A message needs: an active customer (not blocked or anonymised), a
 * WhatsApp number, and a consent that is in force for exactly this purpose
 * on WhatsApp - a reminder consent never allows marketing and the other way
 * round. Marketing also respects the frequency limit: at most one marketing
 * message per customer within marketing_gap_days.
 */
final class SendPolicy
{
    /** Null when the message may go; otherwise the reason (Message::SKIP_REASONS). */
    public function denialReason(?Customer $customer, ConsentPurpose $purpose, int $gapDays = 0, ?Message $except = null): ?string
    {
        if ($customer === null) {
            return 'customer_missing';
        }

        if ($customer->status === CustomerStatus::Anonymized) {
            return 'customer_anonymized';
        }

        if ($customer->status !== CustomerStatus::Active) {
            return 'customer_blocked';
        }

        if ($customer->whatsappNumber() === null) {
            return 'no_number';
        }

        if (! $customer->hasConsent($purpose, Channel::WhatsApp)) {
            return 'no_consent';
        }

        if ($purpose === ConsentPurpose::Marketing && $this->messagedRecently($customer, $gapDays, $except)) {
            return 'frequency_cap';
        }

        return null;
    }

    /**
     * Narrows a customer query to those who may get a message of this
     * purpose. The exact checks run again before sending.
     */
    public function eligibleCustomers(Builder $query, ConsentPurpose $purpose, int $gapDays = 0): Builder
    {
        $query->where('customers.status', CustomerStatus::Active->value)
            ->where('customers.phone_e164', 'like', '+%')
            ->whereHas('consents', fn (Builder $consents) => $consents
                ->where('purpose', $purpose->value)
                ->where('channel', Channel::WhatsApp->value)
                ->where('status', ConsentStatus::Granted->value));

        if ($purpose === ConsentPurpose::Marketing && $gapDays > 0) {
            $query->whereDoesntHave('messages', fn (Builder $messages) => $this->recentMarketing($messages, $gapDays));
        }

        return $query;
    }

    public function messagedRecently(Customer $customer, int $gapDays, ?Message $except = null): bool
    {
        if ($gapDays <= 0) {
            return false;
        }

        return $this->recentMarketing(Message::query()->where('customer_id', $customer->getKey()), $gapDays)
            ->when($except?->exists, fn (Builder $query) => $query->whereKeyNot($except->getKey()))
            ->exists();
    }

    /** Marketing messages that went (or may have gone) out within the gap. */
    private function recentMarketing(Builder $messages, int $gapDays): Builder
    {
        $since = now()->subDays($gapDays);

        return $messages
            ->where('purpose', ConsentPurpose::Marketing->value)
            ->where('is_test', false)
            ->whereIn('status', [
                MessageStatus::Sending->value,
                MessageStatus::Sent->value,
                MessageStatus::Delivered->value,
                MessageStatus::Read->value,
                MessageStatus::Unknown->value,
            ])
            ->where(fn (Builder $query) => $query
                ->where('sent_at', '>=', $since)
                ->orWhere(fn (Builder $query) => $query->whereNull('sent_at')->where('last_attempt_at', '>=', $since)));
    }
}
