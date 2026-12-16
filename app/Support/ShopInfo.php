<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * The shop details shown on the storefront, read from what the owner saves
 * under Admin → Parametrlər (App\Models\Setting, falling back to
 * config/shop.php). Every field is optional: an empty field is simply not
 * shown anywhere - no phone number, address or delivery term is made up.
 *
 * One instance per request (scoped binding in AppServiceProvider); saving a
 * setting forgets it so the next read sees the new value.
 */
final class ShopInfo
{
    /** @var array<string, mixed> */
    private array $cache = [];

    private ?Collection $categories = null;

    public function name(): string
    {
        return (string) config('shop.name', "Afrodit's Bouquet");
    }

    public function phone(): ?string
    {
        return $this->text('phone');
    }

    public function phoneHref(): ?string
    {
        $digits = self::internationalDigits($this->phone());

        return $digits === null ? null : 'tel:+' . $digits;
    }

    public function whatsapp(): ?string
    {
        return $this->text('whatsapp');
    }

    /** https://wa.me/994XXXXXXXXX, optionally with a pre-filled message. */
    public function whatsappUrl(?string $message = null): ?string
    {
        $digits = self::internationalDigits($this->whatsapp());

        if ($digits === null) {
            return null;
        }

        return 'https://wa.me/' . $digits . ($message ? '?text=' . rawurlencode($message) : '');
    }

    /** The Instagram handle without "@", whether a handle or a profile link was saved. */
    public function instagramHandle(): ?string
    {
        return self::instagramHandleFrom($this->text('instagram'));
    }

    /** "@name", "name" or "https://www.instagram.com/name/" -> "name". */
    public static function instagramHandleFrom(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $value = (string) preg_replace('~^(?:https?://)?(?:www\.)?instagram\.com/~i', '', $value);
        $value = trim(explode('?', explode('#', $value)[0])[0]);
        $value = trim(explode('/', trim($value, '/'))[0], "@ \t");

        return preg_match('/^[A-Za-z0-9._]{1,30}$/', $value) ? $value : null;
    }

    public function instagramUrl(): ?string
    {
        $handle = $this->instagramHandle();

        return $handle === null ? null : 'https://www.instagram.com/' . $handle . '/';
    }

    public function address(): ?string
    {
        return $this->text('address');
    }

    public function workingHours(): ?string
    {
        return $this->text('working_hours');
    }

    /** The working hours as one short line, for the bar above the header. */
    public function workingHoursLine(): ?string
    {
        $hours = $this->workingHours();

        if ($hours === null) {
            return null;
        }

        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $hours) ?: [])));

        return $lines === [] ? null : mb_substr($lines[0], 0, 60);
    }

    public function announcement(): ?string
    {
        return $this->text('announcement');
    }

    public function deliveryNote(): ?string
    {
        return $this->text('delivery.note');
    }

    /** Delivery fee in AZN, or null when no fee is configured. */
    public function deliveryFee(): ?float
    {
        $fee = $this->number('delivery.fee');

        return $fee !== null && $fee > 0 ? $fee : null;
    }

    public function freeDeliveryThreshold(): ?float
    {
        $threshold = $this->number('delivery.free_threshold');

        return $threshold !== null && $threshold > 0 ? $threshold : null;
    }

    /** @return list<string> delivery time windows offered at checkout */
    public function timeSlots(): array
    {
        $slots = $this->value('delivery.time_slots');

        if (is_string($slots)) {
            $slots = preg_split('/\R/', $slots);
        }

        if (! is_array($slots)) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn ($slot) => is_scalar($slot) ? trim((string) $slot) : '', $slots),
            fn (string $slot) => $slot !== ''
        ));
    }

    public function hasContact(): bool
    {
        return $this->phone() !== null
            || $this->whatsapp() !== null
            || $this->instagramHandle() !== null
            || $this->address() !== null
            || $this->workingHours() !== null;
    }

    /** Categories that have at least one product on sale, alphabetically. */
    public function categories(): Collection
    {
        return $this->categories ??= Category::query()
            ->whereHas('products', fn ($query) => $query->where('is_active', true))
            ->withCount(['products as products_on_sale' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'image']);
    }

    /**
     * Digits of a phone number in international form (994501234567), from
     * whatever the owner typed: "+994 50 123 45 67", "050 123 45 67",
     * "(012) 555 55 55", "00994...". Null when it cannot be a phone number.
     */
    public static function internationalDigits(?string $raw): ?string
    {
        $raw = trim((string) $raw);

        if ($raw === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw);

        if (str_starts_with($raw, '+')) {
            // already international
        } elseif (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            $digits = '994' . substr($digits, 1);
        } elseif (strlen($digits) === 9) {
            $digits = '994' . $digits;
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : null;
    }

    private function value(string $key): mixed
    {
        if (! array_key_exists($key, $this->cache)) {
            $this->cache[$key] = Setting::get($key);
        }

        return $this->cache[$key];
    }

    private function text(string $key): ?string
    {
        $value = $this->value($key);

        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function number(string $key): ?float
    {
        $value = $this->value($key);

        return is_numeric($value) ? (float) $value : null;
    }
}
