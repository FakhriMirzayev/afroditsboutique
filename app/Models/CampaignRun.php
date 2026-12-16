<?php

namespace App\Models;

use App\Enums\CampaignRunStatus;
use App\Enums\MessageStatus;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One yearly execution of a campaign for one holiday date. The unique key
 * (campaign_id, holiday_date) means a campaign can never run twice for the
 * same holiday; messages are tied to the run (run:{run}:customer:{customer}).
 */
class CampaignRun extends Model
{
    public const PAUSE_REASONS = [
        'admin' => 'Administrator dayandırdı',
        'template' => 'Şablon xətası — şablonu yoxlayın',
        'integration' => 'WhatsApp inteqrasiyasında xəta',
        'media' => 'Kampaniyanın şəkli WhatsApp-a yüklənmədi',
    ];

    public const CANCEL_REASONS = [
        'admin' => 'Administrator ləğv etdi',
        'campaign_deactivated' => 'Kampaniya deaktiv edildi',
        'campaign_deleted' => 'Kampaniya silindi',
        'holiday_date_changed' => 'Bayramın tarixi dəyişdi',
    ];

    protected $fillable = [
        'campaign_id',
        'holiday_date',
        'scheduled_at',
        'deadline_at',
        'status',
        'template_snapshot',
        'media_id',
        'media_uploaded_at',
        'eligible_count',
        'counts',
        'prepared_at',
        'started_at',
        'finished_at',
        'paused_at',
        'pause_reason',
        'pause_detail',
        'paused_by_admin_id',
        'cancelled_at',
        'cancel_reason',
        'cancelled_by_admin_id',
    ];

    protected $casts = [
        'status' => CampaignRunStatus::class,
        'template_snapshot' => 'array',
        'counts' => 'array',
        'eligible_count' => 'integer',
        'scheduled_at' => 'datetime',
        'deadline_at' => 'datetime',
        'media_uploaded_at' => 'datetime',
        'prepared_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'paused_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class)->withTrashed();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function pausedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'paused_by_admin_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'cancelled_by_admin_id');
    }

    /** The holiday's calendar date (midnight, Baku). */
    public function holidayDay(): CarbonImmutable
    {
        return BusinessClock::date(substr((string) $this->holiday_date, 0, 10));
    }

    public function isOpen(): bool
    {
        return $this->status instanceof CampaignRunStatus && $this->status->isOpen();
    }

    public function count(MessageStatus|string $status): int
    {
        $key = $status instanceof MessageStatus ? $status->value : $status;

        return (int) ((is_array($this->counts) ? $this->counts : [])[$key] ?? 0);
    }

    /** Messages that reached Meta (sent, delivered or read). */
    public function acceptedCount(): int
    {
        return $this->count(MessageStatus::Sent) + $this->count(MessageStatus::Delivered) + $this->count(MessageStatus::Read);
    }

    public function pendingCount(): int
    {
        return $this->count(MessageStatus::Queued) + $this->count(MessageStatus::Sending);
    }

    /** Recount the messages by status (the row keeps a snapshot for lists). */
    public function refreshCounts(): void
    {
        $counts = $this->messages()
            ->where('is_test', false)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count) => (int) $count)
            ->all();

        $this->forceFill(['counts' => $counts])->saveQuietly();
    }

    public function pauseReasonLabel(): ?string
    {
        return $this->pause_reason ? (self::PAUSE_REASONS[$this->pause_reason] ?? $this->pause_reason) : null;
    }

    public function cancelReasonLabel(): ?string
    {
        return $this->cancel_reason ? (self::CANCEL_REASONS[$this->cancel_reason] ?? $this->cancel_reason) : null;
    }
}
