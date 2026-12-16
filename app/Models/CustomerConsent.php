<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Current consent state for one purpose on one channel. Written only by ConsentService. */
class CustomerConsent extends Model
{
    protected $fillable = [
        'customer_id',
        'purpose',
        'channel',
        'status',
        'granted_at',
        'revoked_at',
    ];

    protected $casts = [
        'purpose' => ConsentPurpose::class,
        'channel' => Channel::class,
        'status' => ConsentStatus::class,
        'granted_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function isGranted(): bool
    {
        return $this->status === ConsentStatus::Granted;
    }
}
