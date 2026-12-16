<?php

namespace App\Services\Campaigns;

use App\Enums\CampaignRunStatus;
use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\CampaignRun;
use App\Services\AuditActor;
use App\Services\AuditLogger;

/**
 * Turns active campaigns into runs: one run per campaign per holiday date
 * (unique key campaign_id + holiday_date), so planning any number of times
 * never creates a second run. A run that has not started follows later
 * changes of the campaign's send time.
 */
final class CampaignPlanner
{
    public function __construct(
        private readonly OccurrenceCalculator $dates,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return int runs created */
    public function planAll(): int
    {
        $created = 0;

        Campaign::query()
            ->where('status', CampaignStatus::Active->value)
            ->with('holiday')
            ->orderBy('id')
            ->each(function (Campaign $campaign) use (&$created) {
                $run = $this->planCampaign($campaign);
                $created += $run?->wasRecentlyCreated ? 1 : 0;
            });

        return $created;
    }

    public function planCampaign(Campaign $campaign): ?CampaignRun
    {
        $holiday = $campaign->holiday;

        if (! $campaign->isActive() || ! $holiday || ! $holiday->is_active) {
            return null;
        }

        $date = $this->dates->next($holiday);

        if ($date === null) {
            // A moving holiday without this year's date: the panel warns.
            return null;
        }

        $scheduledAt = $this->dates->sendMoment($date, (int) $campaign->days_before, (string) $campaign->send_time)->utc();
        $deadline = $this->dates->deadline($date)->utc();

        $existing = CampaignRun::query()
            ->where('campaign_id', $campaign->getKey())
            ->where('holiday_date', $date->format('Y-m-d'))
            ->first();

        if ($existing) {
            if ($existing->status === CampaignRunStatus::Scheduled && ! $existing->scheduled_at->equalTo($scheduledAt)) {
                $existing->forceFill(['scheduled_at' => $scheduledAt, 'deadline_at' => $deadline])->save();
            }

            return $existing;
        }

        // A one-time campaign sends for one holiday only.
        if (! $campaign->repeats_yearly && $campaign->runs()->where('status', CampaignRunStatus::Completed->value)->exists()) {
            return null;
        }

        $run = CampaignRun::query()->createOrFirst(
            ['campaign_id' => $campaign->getKey(), 'holiday_date' => $date->format('Y-m-d')],
            ['scheduled_at' => $scheduledAt, 'deadline_at' => $deadline, 'status' => CampaignRunStatus::Scheduled],
        );

        if ($run->wasRecentlyCreated) {
            $this->audit->record('campaign_run.planned', $run, metadata: [
                'campaign_id' => $campaign->getKey(),
                'holiday_date' => $date->format('Y-m-d'),
                'scheduled_at' => $scheduledAt->toIso8601String(),
            ], actor: AuditActor::system());
        }

        return $run;
    }
}
