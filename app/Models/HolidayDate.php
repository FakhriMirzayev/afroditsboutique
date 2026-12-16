<?php

namespace App\Models;

use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The date of a moving holiday in one year. `date` stays a plain Y-m-d
 * calendar date (Baku), like customer_events.next_occurrence_on.
 */
class HolidayDate extends Model
{
    protected $fillable = [
        'holiday_id',
        'year',
        'date',
        'created_by_admin_id',
    ];

    protected $casts = [
        'year' => 'integer',
    ];

    public function holiday(): BelongsTo
    {
        return $this->belongsTo(Holiday::class);
    }

    public function day(): CarbonImmutable
    {
        return BusinessClock::date(substr((string) $this->date, 0, 10));
    }
}
