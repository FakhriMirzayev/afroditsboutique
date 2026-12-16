<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A request Meta sent to the webhook, kept for messaging.retention.webhook_days
 * days so problems can be traced and statuses processed again.
 */
class WhatsAppWebhookCall extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $table = 'whatsapp_webhook_calls';

    protected $fillable = [
        'signature_valid',
        'payload',
        'processed_at',
        'attempts',
        'needs_retry',
        'error',
    ];

    protected $casts = [
        'signature_valid' => 'boolean',
        'processed_at' => 'datetime',
        'attempts' => 'integer',
        'needs_retry' => 'boolean',
    ];

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays((int) config('messaging.retention.webhook_days', 30)));
    }

    /** @return array<string, mixed> */
    public function decoded(): array
    {
        $data = json_decode((string) $this->payload, true);

        return is_array($data) ? $data : [];
    }
}
