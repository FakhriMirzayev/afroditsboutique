<?php

namespace App\Models;

use App\Support\Phone\PhoneNumber;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The WhatsApp Cloud API connection (a single row, edited in Admin → WhatsApp).
 *
 * The access token, App Secret and webhook verify token are encrypted with
 * APP_KEY and hidden from serialisation; the panel only ever shows their last
 * four characters. If APP_KEY changes they can no longer be read and have to
 * be entered again - the panel says so instead of failing.
 */
class WhatsAppSettings extends Model
{
    public const SECRETS = ['access_token', 'app_secret', 'verify_token'];

    protected $table = 'whatsapp_settings';

    protected $fillable = [
        'is_enabled',
        'phone_number_id',
        'waba_id',
        'app_id',
        'access_token',
        'app_secret',
        'verify_token',
        'api_version',
        'display_phone_number',
        'verified_name',
        'quality_rating',
        'rate_per_minute',
        'daily_limit',
        'marketing_gap_days',
        'test_numbers',
        'last_checked_at',
        'last_check_ok',
        'last_check_error',
        'suspended_at',
        'suspended_reason',
        'updated_by_admin_id',
    ];

    protected $hidden = self::SECRETS;

    protected $casts = [
        'is_enabled' => 'boolean',
        'access_token' => 'encrypted',
        'app_secret' => 'encrypted',
        'verify_token' => 'encrypted',
        'rate_per_minute' => 'integer',
        'daily_limit' => 'integer',
        'marketing_gap_days' => 'integer',
        'test_numbers' => 'array',
        'last_checked_at' => 'datetime',
        'last_check_ok' => 'boolean',
        'suspended_at' => 'datetime',
    ];

    /** The saved settings, or unsaved defaults when nothing was entered yet. */
    public static function current(): self
    {
        return static::query()->orderBy('id')->first() ?? new static([
            'is_enabled' => false,
            'rate_per_minute' => (int) config('messaging.defaults.rate_per_minute', 60),
            'daily_limit' => (int) config('messaging.defaults.daily_limit', 250),
            'marketing_gap_days' => (int) config('messaging.defaults.marketing_gap_days', 3),
        ]);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by_admin_id');
    }

    /** A decrypted secret, or null when it is empty or cannot be decrypted. */
    public function secret(string $key): ?string
    {
        if (! in_array($key, self::SECRETS, true) || ($this->getRawOriginal($key) === null && ! $this->isDirty($key))) {
            return null;
        }

        try {
            $value = $this->getAttribute($key);
        } catch (DecryptException) {
            return null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Stored, but encrypted with a different APP_KEY. */
    public function secretUnreadable(string $key): bool
    {
        return $this->getRawOriginal($key) !== null && $this->secret($key) === null;
    }

    /** "•••• 1a2b" for the form; never the secret itself. */
    public function secretHint(string $key): ?string
    {
        $value = $this->secret($key);

        return $value === null ? null : '•••• ' . mb_substr($value, -4);
    }

    public function apiVersion(): string
    {
        return $this->api_version ?: (string) config('messaging.whatsapp.api_version');
    }

    /** Everything needed to call the API is filled in and readable. */
    public function hasCredentials(): bool
    {
        return filled($this->phone_number_id)
            && filled($this->waba_id)
            && $this->secret('access_token') !== null
            && $this->secret('app_secret') !== null;
    }

    /** Messages may be sent right now. */
    public function isReady(): bool
    {
        return $this->exists
            && $this->is_enabled
            && $this->hasCredentials()
            && $this->last_check_ok === true
            && $this->suspended_at === null;
    }

    /**
     * not_configured | unreadable | unchecked | check_failed | suspended | disabled | active
     */
    public function state(): string
    {
        return match (true) {
            ! $this->exists || (blank($this->phone_number_id) && blank($this->waba_id) && $this->getRawOriginal('access_token') === null) => 'not_configured',
            collect(['access_token', 'app_secret'])->contains(fn ($key) => $this->secretUnreadable($key)) => 'unreadable',
            ! $this->hasCredentials() => 'not_configured',
            $this->last_check_ok === null => 'unchecked',
            $this->last_check_ok === false => 'check_failed',
            $this->suspended_at !== null => 'suspended',
            ! $this->is_enabled => 'disabled',
            default => 'active',
        };
    }

    public function stateLabel(): string
    {
        return match ($this->state()) {
            'not_configured' => 'Qoşulmayıb',
            'unreadable' => 'Məlumatlar yenidən daxil edilməlidir',
            'unchecked' => 'Bağlantı yoxlanılmayıb',
            'check_failed' => 'Bağlantı xətası',
            'suspended' => 'Göndəriş dayandırılıb (Meta xətası)',
            'disabled' => 'Hazırdır, göndəriş söndürülüb',
            default => 'Aktiv',
        };
    }

    public function stateTone(): string
    {
        return match ($this->state()) {
            'active' => 'on',
            'disabled', 'unchecked' => 'info',
            'not_configured' => 'off',
            default => 'blocked',
        };
    }

    /** @return list<PhoneNumber> */
    public function testNumbers(): array
    {
        return array_values(array_filter(array_map(
            fn ($number) => PhoneNumber::tryParse(is_string($number) ? $number : null),
            is_array($this->test_numbers) ? $this->test_numbers : []
        )));
    }

    public function isTestNumber(PhoneNumber $number): bool
    {
        foreach ($this->testNumbers() as $test) {
            if ($test->equals($number)) {
                return true;
            }
        }

        return false;
    }
}
