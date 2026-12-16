<?php

namespace App\Models;

use App\Enums\HolidayDateType;
use App\Services\Campaigns\OccurrenceCalculator;
use App\Support\Crm\Calendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A holiday the shop may run campaigns for (8 March, Novruz, ...). */
class Holiday extends Model
{
    protected $fillable = [
        'name',
        'date_type',
        'month',
        'day',
        'is_active',
        'note',
        'suggestion_key',
        'created_by_admin_id',
    ];

    protected $casts = [
        'date_type' => HolidayDateType::class,
        'month' => 'integer',
        'day' => 'integer',
        'is_active' => 'boolean',
    ];

    public function dates(): HasMany
    {
        return $this->hasMany(HolidayDate::class)->orderBy('year');
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isFixed(): bool
    {
        return $this->date_type === HolidayDateType::Fixed;
    }

    /** The holiday's next date, today included (Baku). */
    public function nextDate(?CarbonInterface $today = null): ?CarbonImmutable
    {
        return app(OccurrenceCalculator::class)->next($this, $today);
    }

    /** "8 mart" for a fixed holiday, otherwise a note that it moves. */
    public function dateLabel(): string
    {
        return $this->isFixed() && $this->month && $this->day
            ? Calendar::dayMonth($this->day, $this->month)
            : 'Tarix hər il daxil edilir';
    }
}
