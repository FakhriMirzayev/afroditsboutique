<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Category extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'image',
    ];

    protected $appends = ['image_url'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * The URL of the category photo, or null when there is none or the file
     * is missing. Uploads live on the 'public' disk ('categories/<uuid>.webp');
     * the disk is asked directly, so the photo still opens when the
     * public/storage symlink is missing (the /storage route serves it).
     */
    public function getImageUrlAttribute(): ?string
    {
        $image = $this->image;

        if (! $image) {
            return null;
        }

        if (Str::startsWith($image, ['http://', 'https://', '//'])) {
            return $image;
        }

        $image = ltrim($image, '/');

        if (is_file(public_path($image))) {
            return asset($image);
        }

        foreach ([$image, 'categories/' . basename($image)] as $candidate) {
            if (Storage::disk('public')->exists($candidate)) {
                return asset('storage/' . $candidate);
            }
        }

        return null;
    }
}
