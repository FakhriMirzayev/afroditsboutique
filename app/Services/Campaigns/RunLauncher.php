<?php

namespace App\Services\Campaigns;

use App\Enums\CampaignRunStatus;
use App\Jobs\PrepareCampaignRun;
use App\Models\CampaignRun;
use App\Services\AuditActor;
use App\Services\AuditLogger;
use App\Services\Messaging\Gateway;

/**
 * Called every minute: starts the runs whose send time has come, expires
 * runs whose holiday is over, restarts a preparation whose job was lost and
 * completes runs that have nothing left to send.
 *
 * A run is moved from "scheduled" to "preparing" with one conditional
 * UPDATE: if two schedulers ran at once, only one would win. Without a
 * working WhatsApp integration the run stops at "no integration" and no
 * message is created.
 */
final class RunLauncher
{
    private const STUCK_PREPARING_MINUTES = 10;

    public function __construct(
        private readonly Gateway $gateway,
        private readonly CampaignControl $control,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return array{launched: int, no_integration: int, expired: int} */
    public function launchDue(): array
    {
        $result = ['launched' => 0, 'no_integration' => 0, 'expired' => 0];

        /*
         | The holiday is over. A run that sent everything it had is
         | completed; whatever is left (not started, paused, still sending)
         | expires with its queued messages - a holiday greeting after the
         | holiday is never sent.
         */
        CampaignRun::query()
            ->whereIn('status', CampaignRunStatus::openValues())
            ->where('deadline_at', '<=', now())
            ->get()
            ->each(function (CampaignRun $run) use (&$result) {
                $this->control->completeIfDone($run);

                if ($this->control->expireRun($run->refresh())) {
                    $result['expired']++;
                }
            });

        $due = CampaignRun::query()
            ->with('campaign.holiday')
            ->where('status', CampaignRunStatus::Scheduled->value)
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->get();

        foreach ($due as $run) {
            if (! $run->campaign || ! $run->campaign->isActive()) {
                $this->control->cancelRun($run, 'campaign_deactivated');

                continue;
            }

            // A switched-off holiday holds its runs (they expire when it is over).
            if (! $run->campaign->holiday?->is_active) {
                continue;
            }

            if (! $this->gateway->isReady()) {
                $stopped = CampaignRun::query()
                    ->whereKey($run->getKey())
                    ->where('status', CampaignRunStatus::Scheduled->value)
                    ->update(['status' => CampaignRunStatus::NoIntegration->value, 'updated_at' => now()]);

                if ($stopped === 1) {
                    $result['no_integration']++;
                    $this->audit->record('campaign_run.no_integration', $run, metadata: ['campaign_id' => $run->campaign_id], actor: AuditActor::system());
                }

                continue;
            }

            $started = CampaignRun::query()
                ->whereKey($run->getKey())
                ->where('status', CampaignRunStatus::Scheduled->value)
                ->update(['status' => CampaignRunStatus::Preparing->value, 'started_at' => now(), 'updated_at' => now()]);

            if ($started === 1) {
                $result['launched']++;
                $this->audit->record('campaign_run.started', $run, metadata: ['campaign_id' => $run->campaign_id], actor: AuditActor::system());
                PrepareCampaignRun::dispatch($run->getKey());
            }
        }

        // A preparation whose job never finished: hand it over again (idempotent).
        CampaignRun::query()
            ->where('status', CampaignRunStatus::Preparing->value)
            ->where('updated_at', '<', now()->subMinutes(self::STUCK_PREPARING_MINUTES))
            ->get()
            ->each(function (CampaignRun $run) {
                $run->touch();
                PrepareCampaignRun::dispatch($run->getKey());
            });

        // Keep the result numbers fresh and close finished runs.
        CampaignRun::query()
            ->where('status', CampaignRunStatus::Sending->value)
            ->get()
            ->each(function (CampaignRun $run) {
                $run->refreshCounts();
                $this->control->completeIfDone($run);
            });

        return $result;
    }
}
