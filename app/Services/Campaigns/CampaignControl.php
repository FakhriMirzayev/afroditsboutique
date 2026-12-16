<?php

namespace App\Services\Campaigns;

use App\Enums\CampaignRunStatus;
use App\Enums\CampaignStatus;
use App\Enums\MessageStatus;
use App\Models\Admin;
use App\Models\Campaign;
use App\Models\CampaignRun;
use App\Models\Holiday;
use App\Models\Message;
use App\Services\AuditActor;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Switching campaigns and their runs on and off.
 *
 *  - Pause («Dayandır») a run: nothing more is sent; queued messages wait.
 *    «Davam et» continues it (until the end of the holiday).
 *  - Cancel («Ləğv et») a run: queued messages are cancelled in one UPDATE;
 *    final for that year.
 *  - Deactivate a campaign: its open run is cancelled. If it is activated
 *    again before the holiday is over, that run continues - messages already
 *    sent are never sent again (one per customer per run).
 *  - Delete a campaign: open run cancelled, campaign archived (history kept).
 *
 * Status changes are single conditional UPDATEs, so a worker that is about
 * to send re-reads the run and sees the change.
 */
final class CampaignControl
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CampaignReadiness $readiness,
        private readonly CampaignPlanner $planner,
    ) {
    }

    /** @return list<string> problems that stop activation (empty = activated) */
    public function activate(Campaign $campaign, Admin $admin): array
    {
        $problems = $this->readiness->blockers($campaign);

        if ($problems !== []) {
            return $problems;
        }

        DB::transaction(function () use ($campaign, $admin) {
            $from = $campaign->status->value;

            $campaign->forceFill([
                'status' => CampaignStatus::Active,
                'activated_at' => now(),
                'activated_by_admin_id' => $admin->getKey(),
            ])->save();

            $this->reviveDeactivatedRun($campaign);

            $this->audit->record('campaign.activated', $campaign, changes: ['status' => ['from' => $from, 'to' => CampaignStatus::Active->value]], metadata: ['name' => $campaign->name]);
        });

        $this->planner->planCampaign($campaign->fresh());

        return [];
    }

    public function deactivate(Campaign $campaign, Admin $admin): void
    {
        DB::transaction(function () use ($campaign, $admin) {
            $from = $campaign->status->value;

            $campaign->forceFill(['status' => CampaignStatus::Paused])->save();

            foreach ($this->openRuns($campaign) as $run) {
                $this->cancelRun($run, 'campaign_deactivated', $admin);
            }

            $this->audit->record('campaign.deactivated', $campaign, changes: ['status' => ['from' => $from, 'to' => CampaignStatus::Paused->value]], metadata: ['name' => $campaign->name]);
        });
    }

    /** Delete = archive: the open run is cancelled, history stays. */
    public function archive(Campaign $campaign, Admin $admin): void
    {
        DB::transaction(function () use ($campaign, $admin) {
            foreach ($this->openRuns($campaign) as $run) {
                $this->cancelRun($run, 'campaign_deleted', $admin);
            }

            $campaign->forceFill(['status' => CampaignStatus::Archived])->save();
            $campaign->delete();

            $this->audit->record('campaign.deleted', $campaign, metadata: ['name' => $campaign->name]);
        });
    }

    public function pauseRun(CampaignRun $run, string $reason, ?string $detail = null, ?Admin $admin = null): bool
    {
        $paused = CampaignRun::query()
            ->whereKey($run->getKey())
            ->whereIn('status', [
                CampaignRunStatus::Scheduled->value,
                CampaignRunStatus::NoIntegration->value,
                CampaignRunStatus::Preparing->value,
                CampaignRunStatus::Sending->value,
            ])
            ->update([
                'status' => CampaignRunStatus::Paused->value,
                'paused_at' => now(),
                'pause_reason' => $reason,
                'pause_detail' => $detail !== null ? mb_substr($detail, 0, 500) : null,
                'paused_by_admin_id' => $admin?->getKey(),
                'updated_at' => now(),
            ]);

        if ($paused !== 1) {
            return false;
        }

        $run->refresh();

        $this->audit->record('campaign_run.paused', $run, metadata: [
            'campaign_id' => $run->campaign_id,
            'reason' => $reason,
            'detail' => $detail !== null ? mb_substr($detail, 0, 300) : null,
        ], actor: $admin ? AuditActor::admin($admin) : AuditActor::system());

        return true;
    }

    /** Every run that is preparing or sending (e.g. Meta refused the account). */
    public function pauseAllSending(string $reason, ?string $detail = null): int
    {
        $paused = 0;

        CampaignRun::query()
            ->whereIn('status', [CampaignRunStatus::Preparing->value, CampaignRunStatus::Sending->value])
            ->get()
            ->each(function (CampaignRun $run) use ($reason, $detail, &$paused) {
                $paused += (int) $this->pauseRun($run, $reason, $detail);
            });

        return $paused;
    }

    /**
     * Continues a paused (or "no integration") run.
     *
     * @return string outcome: resumed | scheduled | expired | not_paused
     */
    public function resumeRun(CampaignRun $run, Admin $admin): string
    {
        if (! in_array($run->status, [CampaignRunStatus::Paused, CampaignRunStatus::NoIntegration], true)) {
            return 'not_paused';
        }

        if ($run->deadline_at->lte(now())) {
            $this->expireRun($run);

            return 'expired';
        }

        // Not prepared yet: back to the schedule; prepared: continue sending.
        $prepared = $run->prepared_at !== null;
        $status = $prepared ? CampaignRunStatus::Sending : CampaignRunStatus::Scheduled;

        $resumed = CampaignRun::query()
            ->whereKey($run->getKey())
            ->whereIn('status', [CampaignRunStatus::Paused->value, CampaignRunStatus::NoIntegration->value])
            ->update([
                'status' => $status->value,
                'scheduled_at' => $prepared || $run->scheduled_at->gt(now()) ? $run->scheduled_at : now(),
                'paused_at' => null,
                'pause_reason' => null,
                'pause_detail' => null,
                'paused_by_admin_id' => null,
                'updated_at' => now(),
            ]);

        if ($resumed !== 1) {
            return 'not_paused';
        }

        // Hand waiting messages to the dispatcher again.
        Message::query()
            ->where('campaign_run_id', $run->getKey())
            ->where('status', MessageStatus::Queued->value)
            ->update(['dispatched_at' => null]);

        $run->refresh();

        $this->audit->record('campaign_run.resumed', $run, metadata: ['campaign_id' => $run->campaign_id], actor: AuditActor::admin($admin));

        return $prepared ? 'resumed' : 'scheduled';
    }

    public function cancelRun(CampaignRun $run, string $reason, ?Admin $admin = null): bool
    {
        $cancelled = CampaignRun::query()
            ->whereKey($run->getKey())
            ->whereIn('status', CampaignRunStatus::openValues())
            ->update([
                'status' => CampaignRunStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                'cancelled_by_admin_id' => $admin?->getKey(),
                'updated_at' => now(),
            ]);

        if ($cancelled !== 1) {
            return false;
        }

        Message::query()
            ->where('campaign_run_id', $run->getKey())
            ->where('status', MessageStatus::Queued->value)
            ->update([
                'status' => MessageStatus::Cancelled->value,
                'skip_reason' => $reason === 'admin' ? 'run_cancelled' : $reason,
                'updated_at' => now(),
            ]);

        $run->refresh();
        $run->refreshCounts();

        $this->audit->record('campaign_run.cancelled', $run, metadata: ['campaign_id' => $run->campaign_id, 'reason' => $reason], actor: $admin ? AuditActor::admin($admin) : AuditActor::system());

        return true;
    }

    /** The holiday ended before the run could finish. @return bool whether it expired */
    public function expireRun(CampaignRun $run): bool
    {
        $expired = CampaignRun::query()
            ->whereKey($run->getKey())
            ->whereIn('status', CampaignRunStatus::openValues())
            ->update(['status' => CampaignRunStatus::Expired->value, 'finished_at' => now(), 'updated_at' => now()]);

        if ($expired !== 1) {
            return false;
        }

        Message::query()
            ->where('campaign_run_id', $run->getKey())
            ->where('status', MessageStatus::Queued->value)
            ->update(['status' => MessageStatus::Expired->value, 'updated_at' => now()]);

        $run->refresh();
        $run->refreshCounts();

        $this->audit->record('campaign_run.expired', $run, metadata: ['campaign_id' => $run->campaign_id], actor: AuditActor::system());

        return true;
    }

    /**
     * After a holiday's date was changed: runs that have not started and are
     * planned for a date the holiday no longer has are cancelled, then the
     * campaigns are planned again for the right date.
     */
    public function replanHoliday(Holiday $holiday, ?Admin $admin = null): void
    {
        $dates = app(OccurrenceCalculator::class);

        CampaignRun::query()
            ->whereIn('status', [CampaignRunStatus::Scheduled->value, CampaignRunStatus::NoIntegration->value])
            ->whereHas('campaign', fn ($query) => $query->withTrashed()->where('holiday_id', $holiday->getKey()))
            ->get()
            ->each(function (CampaignRun $run) use ($holiday, $dates, $admin) {
                $date = $dates->inYear($holiday, $run->holidayDay()->year);

                if ($date === null || $date->format('Y-m-d') !== $run->holidayDay()->format('Y-m-d')) {
                    $this->cancelRun($run, 'holiday_date_changed', $admin);
                }
            });

        Campaign::query()
            ->where('holiday_id', $holiday->getKey())
            ->where('status', CampaignStatus::Active->value)
            ->with('holiday')
            ->get()
            ->each(fn (Campaign $campaign) => $this->planner->planCampaign($campaign));
    }

    /** A sending run with nothing left in the queue is complete. */
    public function completeIfDone(CampaignRun $run): void
    {
        if ($run->status !== CampaignRunStatus::Sending) {
            return;
        }

        if (Message::query()->where('campaign_run_id', $run->getKey())->whereIn('status', MessageStatus::pendingValues())->exists()) {
            return;
        }

        $completed = CampaignRun::query()
            ->whereKey($run->getKey())
            ->where('status', CampaignRunStatus::Sending->value)
            ->update(['status' => CampaignRunStatus::Completed->value, 'finished_at' => now(), 'updated_at' => now()]);

        if ($completed !== 1) {
            return;
        }

        $run->refresh();
        $run->refreshCounts();

        $this->audit->record('campaign_run.completed', $run, metadata: [
            'campaign_id' => $run->campaign_id,
            'counts' => $run->counts,
        ], actor: AuditActor::system());

        $campaign = $run->campaign;

        if ($campaign && ! $campaign->repeats_yearly && $campaign->status === CampaignStatus::Active) {
            $campaign->forceFill(['status' => CampaignStatus::Finished])->save();
        }
    }

    /** @return \Illuminate\Support\Collection<int, CampaignRun> */
    private function openRuns(Campaign $campaign)
    {
        return $campaign->runs()->whereIn('status', CampaignRunStatus::openValues())->get();
    }

    /**
     * After re-activation: the run cancelled by the deactivation continues
     * if its holiday is not over (its cancelled messages are queued again;
     * the check before sending decides each one).
     */
    private function reviveDeactivatedRun(Campaign $campaign): void
    {
        $run = $campaign->runs()
            ->where('status', CampaignRunStatus::Cancelled->value)
            ->where('cancel_reason', 'campaign_deactivated')
            ->where('deadline_at', '>', now())
            ->orderBy('holiday_date')
            ->first();

        if (! $run) {
            return;
        }

        $prepared = $run->prepared_at !== null;

        $run->forceFill([
            'status' => $prepared ? CampaignRunStatus::Sending : CampaignRunStatus::Scheduled,
            'cancelled_at' => null,
            'cancel_reason' => null,
            'cancelled_by_admin_id' => null,
        ])->save();

        Message::query()
            ->where('campaign_run_id', $run->getKey())
            ->where('status', MessageStatus::Cancelled->value)
            ->where('skip_reason', 'campaign_deactivated')
            ->update([
                'status' => MessageStatus::Queued->value,
                'skip_reason' => null,
                'dispatched_at' => null,
                'next_attempt_at' => now(),
                'updated_at' => now(),
            ]);

        $run->refreshCounts();

        $this->audit->record('campaign_run.resumed', $run, metadata: ['campaign_id' => $run->campaign_id, 'reason' => 'campaign_activated']);
    }
}
