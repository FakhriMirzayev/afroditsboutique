<?php

namespace App\Models;

use App\Enums\AuditActorType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only record of who changed what. Written by App\Services\AuditLogger;
 * existing rows can never be updated or deleted through the application.
 * `php artisan model:prune` removes rows older than crm.audit_retention_months.
 */
class AuditLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $fillable = [
        'actor_type',
        'actor_id',
        'action',
        'subject_type',
        'subject_id',
        'customer_id',
        'changes',
        'metadata',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'actor_type' => AuditActorType::class,
        'changes' => 'array',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function actorAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'actor_id');
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths((int) config('crm.audit_retention_months', 24)));
    }
}
