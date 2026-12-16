<?php

namespace App\Services\Crm;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\ConsentStatus;
use App\Models\Admin;
use App\Models\ConsentEvent;
use App\Models\Customer;
use App\Models\CustomerConsent;
use App\Models\Order;
use App\Services\AuditActor;
use App\Services\AuditLogger;
use Illuminate\Support\Str;

/**
 * The only way consent changes. Each change updates the current state
 * (customer_consents) and appends proof (consent_events) with the exact
 * wording, source, IP and user agent. Purposes are independent: a reminder
 * consent never implies a marketing consent, and the other way round.
 */
class ConsentService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @return bool whether the state changed (false if it was already granted) */
    public function grant(
        Customer $customer,
        ConsentPurpose $purpose,
        Channel $channel,
        ConsentSource $source,
        ?string $wording = null,
        ?string $wordingVersion = null,
        ?Order $order = null,
        ?Admin $admin = null,
        ?AuditActor $actor = null,
    ): bool {
        $consent = $this->current($customer, $purpose, $channel);

        if ($consent->exists && $consent->status === ConsentStatus::Granted) {
            return false;
        }

        $consent->fill([
            'status' => ConsentStatus::Granted,
            'granted_at' => now(),
            'revoked_at' => null,
        ])->save();

        $this->proof($customer, $purpose, $channel, ConsentStatus::Granted, $source, $wording, $wordingVersion, $order, $admin);

        $this->audit->record(
            'consent.granted',
            $consent,
            $customer,
            metadata: ['purpose' => $purpose->value, 'channel' => $channel->value, 'source' => $source->value],
            actor: $actor,
        );

        return true;
    }

    /** @return bool whether the state changed (false if it was already revoked) */
    public function revoke(
        Customer $customer,
        ConsentPurpose $purpose,
        Channel $channel,
        ConsentSource $source,
        ?string $note = null,
        ?Admin $admin = null,
        ?AuditActor $actor = null,
    ): bool {
        $consent = $this->current($customer, $purpose, $channel);

        if ($consent->exists && $consent->status === ConsentStatus::Revoked) {
            return false;
        }

        $consent->fill([
            'status' => ConsentStatus::Revoked,
            'revoked_at' => now(),
        ])->save();

        $this->proof($customer, $purpose, $channel, ConsentStatus::Revoked, $source, $note, null, null, $admin);

        $this->audit->record(
            'consent.revoked',
            $consent,
            $customer,
            metadata: ['purpose' => $purpose->value, 'channel' => $channel->value, 'source' => $source->value],
            actor: $actor,
        );

        return true;
    }

    private function current(Customer $customer, ConsentPurpose $purpose, Channel $channel): CustomerConsent
    {
        return CustomerConsent::query()
            ->where('customer_id', $customer->getKey())
            ->where('purpose', $purpose->value)
            ->where('channel', $channel->value)
            ->lockForUpdate()
            ->first()
            ?? new CustomerConsent([
                'customer_id' => $customer->getKey(),
                'purpose' => $purpose,
                'channel' => $channel,
            ]);
    }

    private function proof(
        Customer $customer,
        ConsentPurpose $purpose,
        Channel $channel,
        ConsentStatus $action,
        ConsentSource $source,
        ?string $wording,
        ?string $wordingVersion,
        ?Order $order,
        ?Admin $admin,
    ): void {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        ConsentEvent::create([
            'customer_id' => $customer->getKey(),
            'purpose' => $purpose,
            'channel' => $channel,
            'action' => $action,
            'source' => $source,
            'wording' => $wording,
            'wording_version' => $wordingVersion,
            'order_id' => $order?->getKey(),
            'admin_id' => $admin?->getKey(),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit($request->userAgent(), 250, '') : null,
        ]);
    }
}
