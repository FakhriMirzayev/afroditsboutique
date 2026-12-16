<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentStatus;
use App\Enums\CustomerStatus;
use App\Enums\RecordSource;
use App\Support\Phone\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    /*
     | The statistics columns (orders_count, total_spent, ...) are not
     | fillable: only CustomerStatsService writes them, recalculating from
     | the orders table so they can never drift.
     */
    protected $fillable = [
        'phone_e164',
        'full_name',
        'first_name',
        'last_name',
        'email',
        'whatsapp_e164',
        'address',
        'preferred_channel',
        'status',
        'source',
        'created_by_admin_id',
    ];

    protected $casts = [
        'status' => CustomerStatus::class,
        'source' => RecordSource::class,
        'preferred_channel' => Channel::class,
        'orders_count' => 'integer',
        'completed_orders_count' => 'integer',
        'total_spent' => 'decimal:2',
        'first_order_at' => 'datetime',
        'last_order_at' => 'datetime',
        'anonymized_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'active',
        'preferred_channel' => 'whatsapp',
    ];

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(CustomerEvent::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(CustomerConsent::class);
    }

    public function consentEvents(): HasMany
    {
        return $this->hasMany(ConsentEvent::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CustomerNote::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /** WhatsApp messages sent (or due) to this customer. */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    public function phone(): ?PhoneNumber
    {
        return PhoneNumber::tryParse($this->phone_e164);
    }

    /** The number WhatsApp messages go to. */
    public function whatsappNumber(): ?PhoneNumber
    {
        return PhoneNumber::tryParse($this->whatsapp_e164 ?: $this->phone_e164);
    }

    public function getMaskedPhoneAttribute(): string
    {
        return $this->phone()?->masked() ?? '—';
    }

    public function getFormattedPhoneAttribute(): string
    {
        return $this->phone()?->formatted() ?? '—';
    }

    public function isActive(): bool
    {
        return $this->status === CustomerStatus::Active;
    }

    public function hasConsent(ConsentPurpose $purpose, Channel $channel): bool
    {
        return $this->consents()
            ->where('purpose', $purpose->value)
            ->where('channel', $channel->value)
            ->where('status', ConsentStatus::Granted->value)
            ->exists();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', CustomerStatus::Active->value);
    }

    /** Name contains the term, or the phone contains its digits. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $digits = preg_replace('/\D+/', '', $term);
        $exact = PhoneNumber::tryParse($term);

        return $query->where(function (Builder $q) use ($term, $digits, $exact) {
            $q->where('full_name', 'like', '%' . addcslashes($term, '%_\\') . '%');

            if ($exact) {
                $q->orWhere('phone_e164', $exact->e164());
            } elseif (strlen($digits) >= 4) {
                $q->orWhere('phone_e164', 'like', '%' . $digits . '%');
            }
        });
    }
}
