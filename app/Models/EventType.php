<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventType extends Model
{
    protected $fillable = [
        'key',
        'name',
        'is_recurring_default',
        'recommended_category_id',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_recurring_default' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function recommendedCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'recommended_category_id');
    }

    public function customerEvents(): HasMany
    {
        return $this->hasMany(CustomerEvent::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
