<?php

namespace App\Models;

use App\Enums\ConsentPurpose;
use App\Enums\MessageStatus;
use App\Enums\SendFailure;
use App\Support\Phone\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One WhatsApp message to one recipient. The row is the single source of
 * truth for that message: it is created before anything is sent, every
 * attempt and every status from Meta is written to it, and Meta's real
 * answer is stored in provider_response. `php artisan model:prune` removes
 * rows older than messaging.retention.messages_months.
 */
class Message extends Model
{
    use MassPrunable;

    public const SKIP_REASONS = [
        'customer_missing' => 'Müştəri yoxdur',
        'customer_blocked' => 'Müştəri bloklanıb',
        'customer_anonymized' => 'Müştəri anonimləşdirilib',
        'no_number' => 'WhatsApp nömrəsi yoxdur',
        'no_consent' => 'Razılıq yoxdur',
        'frequency_cap' => 'Tezlik limiti',
        'campaign_inactive' => 'Kampaniya aktiv deyil',
        'event_inactive' => 'Xatırlatma söndürülüb',
        'reminder_rule_off' => 'Xatırlatma qaydası söndürülüb',
        'template_unusable' => 'Şablon istifadəyə yararsızdır',
        'missing_variable' => 'Şablon dəyişəninin dəyəri yoxdur',
        'not_test_number' => 'Test nömrəsi deyil',
        'run_cancelled' => 'İcra ləğv edildi',
        'campaign_deactivated' => 'Kampaniya deaktiv edildi',
        'campaign_deleted' => 'Kampaniya silindi',
    ];

    protected $fillable = [
        'customer_id',
        'purpose',
        'campaign_run_id',
        'customer_event_id',
        'message_template_id',
        'to_e164',
        'payload',
        'rendered_body',
        'status',
        'skip_reason',
        'attempts',
        'next_attempt_at',
        'deadline_at',
        'dispatched_at',
        'last_attempt_at',
        'sent_at',
        'delivered_at',
        'read_at',
        'failed_at',
        'provider_message_id',
        'provider_response',
        'error_code',
        'error_group',
        'error_message',
        'idempotency_key',
        'is_test',
        'created_by_admin_id',
    ];

    protected $casts = [
        'purpose' => ConsentPurpose::class,
        'status' => MessageStatus::class,
        'error_group' => SendFailure::class,
        'payload' => 'array',
        'provider_response' => 'array',
        'attempts' => 'integer',
        'is_test' => 'boolean',
        'next_attempt_at' => 'datetime',
        'deadline_at' => 'datetime',
        'dispatched_at' => 'datetime',
        'last_attempt_at' => 'datetime',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'read_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function campaignRun(): BelongsTo
    {
        return $this->belongsTo(CampaignRun::class);
    }

    public function customerEvent(): BelongsTo
    {
        return $this->belongsTo(CustomerEvent::class)->withTrashed();
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'message_template_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    public function statusEvents(): HasMany
    {
        return $this->hasMany(MessageStatusEvent::class);
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths((int) config('messaging.retention.messages_months', 24)));
    }

    public function recipient(): ?PhoneNumber
    {
        return PhoneNumber::tryParse($this->to_e164);
    }

    public function maskedRecipient(): string
    {
        return $this->recipient()?->masked() ?? '—';
    }

    public function formattedRecipient(): string
    {
        return $this->recipient()?->formatted() ?? (string) $this->to_e164;
    }

    public function skipReasonLabel(): ?string
    {
        return $this->skip_reason ? (self::SKIP_REASONS[$this->skip_reason] ?? $this->skip_reason) : null;
    }

    /** "131026 — Message undeliverable" or the skip reason, for lists. */
    public function problem(): ?string
    {
        if ($this->skip_reason) {
            return $this->skipReasonLabel();
        }

        if ($this->error_code || $this->error_message) {
            return trim(($this->error_code ? $this->error_code . ' — ' : '') . (string) $this->error_message, ' —');
        }

        return null;
    }

    /** What the message was for: a campaign, a special day or a test. */
    public function sourceLabel(): string
    {
        return match (true) {
            $this->is_test => 'Test mesajı',
            $this->campaign_run_id !== null => 'Kampaniya: ' . ($this->campaignRun?->campaign?->name ?? '—'),
            $this->customer_event_id !== null => 'Xüsusi gün xatırlatması',
            default => '—',
        };
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', MessageStatus::pendingValues());
    }
}
