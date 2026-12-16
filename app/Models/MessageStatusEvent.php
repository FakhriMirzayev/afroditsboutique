<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A status Meta reported for a message, exactly as received (append-only). */
class MessageStatusEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'message_id',
        'status',
        'error_code',
        'occurred_at',
        'payload',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'payload' => 'array',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
