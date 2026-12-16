<?php

namespace App\Services\Messaging;

use App\Models\WhatsAppSettings;
use App\Services\AuditLogger;
use Illuminate\Http\Client\ConnectionException;

/**
 * «Bağlantını yoxla» / `php artisan whatsapp:check`: reads the phone number
 * and the WhatsApp Business Account from Meta with the saved credentials.
 * A successful check is required before sending can be switched on, and it
 * lifts a suspension caused by an account error.
 */
final class ConnectionCheck
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @return array{ok: bool, message: string} */
    public function run(WhatsAppSettings $settings): array
    {
        if (! $settings->exists || ! $settings->hasCredentials()) {
            return ['ok' => false, 'message' => 'Əvvəlcə Phone number ID, WABA ID, access token və App Secret daxil edin.'];
        }

        $client = new WhatsAppClient($settings);

        try {
            $phone = $client->phoneNumber();
            $account = $phone->successful() ? $client->account() : null;
        } catch (ConnectionException $e) {
            return $this->failed($settings, 'Meta ilə əlaqə qurulmadı (graph.facebook.com). Hostinqin çıxış sorğularına icazə verdiyini yoxlayın. ' . $e->getMessage());
        }

        if (! $phone->successful()) {
            return $this->failed($settings, 'Telefon nömrəsi oxunmadı: ' . ApiError::fromResponse($phone)->summary());
        }

        if (! $account || ! $account->successful()) {
            return $this->failed($settings, 'WhatsApp Business hesabı oxunmadı: ' . ($account ? ApiError::fromResponse($account)->summary() : ''));
        }

        $settings->forceFill([
            'display_phone_number' => mb_substr((string) $phone->json('display_phone_number'), 0, 32) ?: null,
            'verified_name' => mb_substr((string) $phone->json('verified_name'), 0, 150) ?: null,
            'quality_rating' => mb_substr((string) $phone->json('quality_rating'), 0, 20) ?: null,
            'last_checked_at' => now(),
            'last_check_ok' => true,
            'last_check_error' => null,
            'suspended_at' => null,
            'suspended_reason' => null,
        ])->save();

        $this->audit->record('whatsapp.checked', $settings, metadata: ['ok' => true]);

        return ['ok' => true, 'message' => 'Bağlantı işləyir: ' . trim(($settings->verified_name ?? '') . ' ' . ($settings->display_phone_number ?? ''))];
    }

    /** @return array{ok: bool, message: string} */
    private function failed(WhatsAppSettings $settings, string $message): array
    {
        $message = mb_substr($message, 0, 500);

        $settings->forceFill([
            'last_checked_at' => now(),
            'last_check_ok' => false,
            'last_check_error' => $message,
        ])->save();

        $this->audit->record('whatsapp.checked', $settings, metadata: ['ok' => false, 'error' => mb_substr($message, 0, 300)]);

        return ['ok' => false, 'message' => $message];
    }
}
