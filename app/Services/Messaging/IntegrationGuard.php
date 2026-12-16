<?php

namespace App\Services\Messaging;

use App\Models\WhatsAppSettings;
use App\Services\AuditActor;
use App\Services\AuditLogger;
use App\Services\Campaigns\CampaignControl;

/**
 * Stops all sending when Meta refuses the account itself (invalid token,
 * missing permission, restricted account). Campaign runs that were sending
 * are paused; an administrator fixes the cause, checks the connection again
 * and resumes them.
 */
final class IntegrationGuard
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CampaignControl $campaigns,
    ) {
    }

    public function suspend(string $reason): void
    {
        $settings = WhatsAppSettings::current();

        if ($settings->exists && $settings->suspended_at === null) {
            $settings->forceFill([
                'suspended_at' => now(),
                'suspended_reason' => mb_substr($reason, 0, 500),
            ])->save();

            $this->audit->record('whatsapp.suspended', $settings, metadata: ['reason' => mb_substr($reason, 0, 300)], actor: AuditActor::system());
        }

        $this->campaigns->pauseAllSending('integration', $reason);
    }
}
