<?php

namespace App\Console\Commands;

use App\Enums\CampaignRunStatus;
use App\Models\CampaignRun;
use App\Models\WhatsAppWebhookCall;
use App\Services\Campaigns\CampaignControl;
use App\Services\Messaging\Outbox;
use App\Services\Messaging\WebhookProcessor;
use Illuminate\Console\Command;

/**
 * Housekeeping every five minutes: queued messages past their last moment
 * become "expired", messages stuck in "sending" become "unknown", and
 * webhook statuses that arrived before the message's answer was saved are
 * processed again.
 */
class MaintainMessages extends Command
{
    private const WEBHOOK_RETRIES = 5;

    protected $signature = 'messages:expire';

    protected $description = 'Vaxtı keçmiş və yarımçıq qalmış mesajları qeyd edir, gecikmiş webhook statuslarını yenidən emal edir.';

    public function handle(Outbox $outbox, WebhookProcessor $webhooks, CampaignControl $campaigns): int
    {
        $expired = $outbox->expireOverdue();
        $unknown = $outbox->markStaleAsUnknown();
        $retried = 0;

        // A run whose last waiting message was just closed is finished.
        if ($expired > 0 || $unknown > 0) {
            CampaignRun::query()
                ->where('status', CampaignRunStatus::Sending->value)
                ->get()
                ->each(function (CampaignRun $run) use ($campaigns) {
                    $run->refreshCounts();
                    $campaigns->completeIfDone($run);
                });
        }

        WhatsAppWebhookCall::query()
            ->where('needs_retry', true)
            ->where('created_at', '>=', now()->subHours(6))
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->each(function (WhatsAppWebhookCall $call) use ($webhooks, &$retried) {
                $result = $webhooks->process($call->decoded());
                $attempts = $call->attempts + 1;

                $call->forceFill([
                    'attempts' => $attempts,
                    'needs_retry' => $result['unmatched'] > 0 && $attempts < self::WEBHOOK_RETRIES,
                    'processed_at' => now(),
                    'error' => $result['unmatched'] > 0 ? 'Tapılmayan mesaj statusu: ' . $result['unmatched'] : null,
                ])->save();

                $retried++;
            });

        $this->info(sprintf('Vaxtı keçib: %d · naməlum: %d · webhook təkrar: %d', $expired, $unknown, $retried));

        return self::SUCCESS;
    }
}
