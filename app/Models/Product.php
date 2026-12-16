<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    // Deleting a product hides it everywhere but keeps it for order history.
    use SoftDeletes;

    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'description',
        'price',
        'old_price',
        'image',
        'stock',
        'featured',
        'is_active',
        'badge',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'old_price' => 'decimal:2',
        'featured' => 'boolean',
        'is_active' => 'boolean',
        'rating' => 'decimal:1',
        'reviews' => 'integer',
        'stock' => 'integer',
    ];

    protected $appends = ['image_url'];

    /**
     * The `image` column holds three different historical formats:
     *
     *   1. 'products/<uuid>.webp'        -> current uploads, public disk (storage/app/public)
     *   2. 'uploads/products/<ts>.jpg'   -> legacy uploads, moved straight into public/
     *   3. '1.jpg'                       -> seeder rows, file never shipped with the project
     *
     * Resolve each one to a URL that actually resolves, instead of
     * assuming '/storage/' + value everywhere. Returns null when the file
     * is genuinely missing so the UI can fall back rather than 404.
     */
    public function getImageUrlAttribute(): ?string
    {
        $image = $this->image;

        if (!$image) {
            return null;
        }

        if (Str::startsWith($image, ['http://', 'https://', '//'])) {
            return $image;
        }

        $image = ltrim($image, '/');
        $basename = basename($image);

        // 1) Legacy uploads that were written straight into public/.
        foreach ([$image, 'uploads/products/' . $basename, 'images/' . $basename] as $candidate) {
            if (is_file(public_path($candidate))) {
                return asset($candidate);
            }
        }

        // 2) Current uploads live on the 'public' disk. Ask the disk directly
        //    instead of probing public/storage: if the symlink is missing or
        //    was flattened (common when a zip is extracted on Windows), the
        //    file still exists and the /storage fallback route will serve it.
        foreach ([$image, 'products/' . $basename] as $candidate) {
            if (Storage::disk('public')->exists($candidate)) {
                return asset('storage/' . $candidate);
            }
        }

        return null;
    }

    /** Products a customer may see and order. */
    public function scopeForStore(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function hasDiscount(): bool
    {
        return $this->old_price !== null && (float) $this->old_price > (float) $this->price;
    }

    /**
     * The label on the product photo: "Endirim" when there is a real old
     * price, otherwise the badge text the admin typed (if any).
     *
     * @return array{text: string, sale: bool}|null
     */
    public function storeBadge(): ?array
    {
        if ($this->hasDiscount()) {
            return ['text' => 'Endirim', 'sale' => true];
        }

        $badge = trim((string) $this->badge);

        return $badge === '' ? null : ['text' => $badge, 'sale' => false];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }
}