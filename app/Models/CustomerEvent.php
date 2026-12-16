<?php

namespace App\Models;

use App\Enums\Relationship;
use App\Enums\RecordSource;
use App\Support\BusinessClock;
use App\Support\Crm\EventOccurrence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A customer's special day (a mother's birthday, an anniversary...).
 *
 * The date only ever comes from the customer at checkout or from an admin
 * in the CRM - never from an order's date or delivery date.
 */
class CustomerEvent extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'customer_id',
        'event_type_id',
        'recipient_name',
        'relationship',
        'event_month',
        'event_day',
        'event_year',
        'is_recurring',
        'reminder_enabled',
        'marketing_enabled',
        'source',
        'source_order_id',
        'created_by_admin_id',
        'verified_at',
        'verified_by_admin_id',
        'archived_at',
        'archive_reason',
        'notes',
    ];

    protected $casts = [
        'relationship' => Relationship::class,
        'source' => RecordSource::class,
        'event_month' => 'integer',
        'event_day' => 'integer',
        'event_year' => 'integer',
        'is_recurring' => 'boolean',
        'reminder_enabled' => 'boolean',
        'marketing_enabled' => 'boolean',
        'verified_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // next_occurrence_on is derived data: recompute whenever the date changes.
        static::saving(function (CustomerEvent $event) {
            if ($event->isDirty(['event_month', 'event_day', 'event_year', 'is_recurring']) || ! $event->exists) {
                $event->refreshNextOccurrence();
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function eventType(): BelongsTo
    {
        return $this->belongsTo(EventType::class);
    }

    public function sourceOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'source_order_id');
    }

    /** Orders placed for this occasion. */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function refreshNextOccurrence(): void
    {
        $next = EventOccurrence::next(
            (int) $this->event_month,
            (int) $this->event_day,
            $this->event_year !== null ? (int) $this->event_year : null,
            (bool) $this->is_recurring,
        );

        $this->next_occurrence_on = $next?->format('Y-m-d');
    }

    /**
     * next_occurrence_on is kept as a plain 'Y-m-d' string (a Baku calendar
     * date, not an instant), so range queries compare dates exactly on every
     * database. This returns it as midnight in the business time zone.
     */
    public function nextOccurrence(): ?CarbonImmutable
    {
        return $this->next_occurrence_on
            ? BusinessClock::date(substr((string) $this->next_occurrence_on, 0, 10))
            : null;
    }

    /** Days until the next occurrence (0 = today), or null if there is none. */
    public function getDaysRemainingAttribute(): ?int
    {
        $next = $this->nextOccurrence();

        return $next ? EventOccurrence::daysUntil($next) : null;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    /** Events whose next occurrence is between today and today + $days. */
    public function scopeUpcomingWithin(Builder $query, int $days): Builder
    {
        $today = BusinessClock::today();

        return $query->notArchived()
            ->whereNotNull('next_occurrence_on')
            ->whereBetween('next_occurrence_on', [
                $today->format('Y-m-d'),
                $today->addDays($days)->format('Y-m-d'),
            ]);
    }
}
