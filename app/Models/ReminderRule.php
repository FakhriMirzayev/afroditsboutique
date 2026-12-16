<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Remind customers N days before their <type> day at HH:MM with template X."
 * A rule for a specific special-day type wins over the rule for all types.
 */
class ReminderRule extends Model
{
    public const MAX_DAYS_BEFORE = 30;

    protected $fillable = [
        'event_type_id',
        'days_before',
        'send_time',
        'message_template_id',
        'is_active',
        'created_by_admin_id',
        'updated_by_admin_id',
    ];

    protected $casts = [
        'days_before' => 'integer',
        'is_active' => 'boolean',
    ];

    public function eventType(): BelongsTo
    {
        return $this->belongsTo(EventType::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'message_template_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function label(): string
    {
        return $this->event_type_id ? ($this->eventType?->name ?? 'Xüsusi gün') : 'Bütün xüsusi günlər';
    }
}
