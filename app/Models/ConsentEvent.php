<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\ConsentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only proof that a consent was given or withdrawn: when, how, from
 * where and with which exact wording. Rows are never changed or deleted.
 */
class ConsentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'customer_id',
        'purpose',
        'channel',
        'action',
        'source',
        'wording',
        'wording_version',
        'order_id',
        'admin_id',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'purpose' => ConsentPurpose::class,
        'channel' => Channel::class,
        'action' => ConsentStatus::class,
        'source' => ConsentSource::class,
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Consent proof cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Consent proof cannot be deleted.'));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }
}
