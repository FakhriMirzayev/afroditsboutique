<?php

namespace App\Models;

use App\Support\ShopInfo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/**
 * Key/value settings edited in the admin panel ("delivery.fee", ...).
 * A key that was never saved falls back to config/shop.php.
 */
class Setting extends Model
{
    private const CACHE_KEY = 'settings.all';

    protected $fillable = [
        'key',
        'value',
        'updated_by_admin_id',
    ];

    protected $casts = [
        'value' => 'json',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => self::forgetCached());
        static::deleted(fn () => self::forgetCached());
    }

    private static function forgetCached(): void
    {
        Cache::forget(self::CACHE_KEY);
        app()->forgetInstance(ShopInfo::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by_admin_id');
    }

    /** The saved value of a key, else its config/shop.php default. */
    public static function get(string $key, mixed $default = null): mixed
    {
        $saved = Cache::rememberForever(
            self::CACHE_KEY,
            fn () => static::query()->pluck('value', 'key')->all()
        );

        if (array_key_exists($key, $saved)) {
            return $saved[$key];
        }

        return config('shop.' . $key, $default);
    }

    public static function put(string $key, mixed $value, ?Admin $admin = null): self
    {
        return static::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'updated_by_admin_id' => $admin?->id]
        );
    }
}
