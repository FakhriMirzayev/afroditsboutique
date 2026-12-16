<?php

namespace App\Services\Campaigns;

use App\Enums\CampaignRunStatus;
use App\Enums\ConsentPurpose;
use App\Enums\MessageStatus;
use App\Jobs\PrepareCampaignRun;
use App\Models\CampaignRun;
use App\Models\Message;
use App\Models\WhatsAppSettings;
use App\Services\AuditActor;
use App\Services\AuditLogger;
use App\Services\Messaging\Gateway;
use App\Services\Messaging\MediaUpload;
use App\Services\Messaging\Outbox;
use Illuminate\Support\Facades\Storage;

/**
 * Prepares a run: freezes the template, uploads the campaign image to
 * WhatsApp once (its media ID is used in every message), then writes one
 * queued message per customer of the audience with the key
 * run:{run}:customer:{customer}. Running it twice cannot create a second
 * message for anyone.
 */
final class RunPreparer
{
    // Each job stops after this many seconds and continues in a new job.
    private const TIME_BUDGET_SECONDS = 20;

    // WhatsApp keeps uploaded media for 30 days.
    private const MEDIA_MAX_AGE_DAYS = 25;

    public function __construct(
        private readonly AudienceBuilder $audience,
        private readonly Outbox $outbox,
        private readonly Gateway $gateway,
        private readonly CampaignControl $control,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return string prepared | continued | paused | cancelled | not_preparing */
    public function prepare(int $runId, int $afterCustomerId = 0): string
    {
        $run = CampaignRun::query()->with(['campaign.template', 'campaign.holiday', 'campaign.product'])->find($runId);

        if (! $run || $run->status !== CampaignRunStatus::Preparing) {
            return 'not_preparing';
        }

        $campaign = $run->campaign;

        if (! $campaign || ! $campaign->isActive()) {
            $this->control->cancelRun($run, 'campaign_deactivated');

            return 'cancelled';
        }

        if ($run->template_snapshot === null) {
            if (! $campaign->template || ! $campaign->template->isUsable()) {
                $this->control->pauseRun($run, 'template', 'Şablon təsdiqlənməyib və ya istifadəyə yararsızdır.');

                return 'paused';
            }

            $run->forceFill(['template_snapshot' => $campaign->template->snapshot()])->save();
        }

        $snapshot = $run->template_snapshot;

        if (($snapshot['header_type'] ?? 'none') === 'image' && ! $this->hasFreshMedia($run)) {
            $upload = $this->uploadImage($campaign->image_path);

            if (! $upload->ok()) {
                $this->control->pauseRun($run, 'media', $upload->error);

                return 'paused';
            }

            $run->forceFill(['media_id' => $upload->id, 'media_uploaded_at' => now()])->save();
        }

        $gapDays = (int) WhatsAppSettings::current()->marketing_gap_days;
        $holidayDate = $run->holidayDay();
        $chunk = max(50, (int) config('messaging.campaigns.chunk_size', 500));
        $started = microtime(true);
        $last = $afterCustomerId;

        do {
            $customers = $this->audience->query($campaign, $gapDays)
                ->where('customers.id', '>', $last)
                ->orderBy('customers.id')
                ->limit($chunk)
                ->get(['customers.*']);

            if ($customers->isEmpty()) {
                break;
            }

            $rows = [];

            foreach ($customers as $customer) {
                $number = $customer->whatsappNumber();

                if (! $number) {
                    continue;
                }

                $built = $this->outbox->build($snapshot, [
                    'customer' => $customer,
                    'campaign' => $campaign,
                    'holiday_date' => $holidayDate,
                    'media_id' => $run->media_id,
                ], $number, [
                    'customer_id' => $customer->getKey(),
                    'purpose' => ConsentPurpose::Marketing->value,
                    'campaign_run_id' => $run->getKey(),
                    'customer_event_id' => null,
                    'idempotency_key' => 'run:' . $run->getKey() . ':customer:' . $customer->getKey(),
                    'deadline_at' => $run->deadline_at,
                ]);

                $row = $built['attributes'];

                if ($built['missing'] !== []) {
                    $row['status'] = MessageStatus::Skipped->value;
                    $row['skip_reason'] = 'missing_variable';
                }

                $rows[] = $row;
            }

            $this->outbox->queueMany($rows);
            $last = (int) $customers->last()->getKey();
            $run->touch();
        } while (microtime(true) - $started < self::TIME_BUDGET_SECONDS);

        if ($customers->isNotEmpty()) {
            PrepareCampaignRun::dispatch($run->getKey(), $last);

            return 'continued';
        }

        $eligible = Message::query()->where('campaign_run_id', $run->getKey())->count();

        $sending = CampaignRun::query()
            ->whereKey($run->getKey())
            ->where('status', CampaignRunStatus::Preparing->value)
            ->update([
                'status' => CampaignRunStatus::Sending->value,
                'prepared_at' => now(),
                'eligible_count' => $eligible,
                'updated_at' => now(),
            ]);

        $run->refresh();
        $run->refreshCounts();

        if ($sending === 1) {
            $this->audit->record('campaign_run.prepared', $run, metadata: ['campaign_id' => $run->campaign_id, 'eligible' => $eligible], actor: AuditActor::system());
            $this->control->completeIfDone($run);
        }

        return 'prepared';
    }

    private function hasFreshMedia(CampaignRun $run): bool
    {
        return $run->media_id !== null
            && $run->media_uploaded_at !== null
            && $run->media_uploaded_at->gt(now()->subDays(self::MEDIA_MAX_AGE_DAYS));
    }

    private function uploadImage(?string $path): MediaUpload
    {
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return MediaUpload::failed('Kampaniyanın şəkli tapılmadı.');
        }

        return $this->gateway->uploadMedia(
            Storage::disk('public')->path($path),
            Storage::disk('public')->mimeType($path) ?: 'image/jpeg',
        );
    }
}
