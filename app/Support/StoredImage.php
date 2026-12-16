<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Laravel\Facades\Image;

/**
 * Uploaded photos (products, categories) in one place: every upload is
 * re-encoded to WEBP and written through the 'public' disk, so the readers
 * (image_url, the /storage fallback route) always look where the file is.
 * Re-encoding also means the browser never gets the visitor's original
 * file, whatever it contained.
 */
final class StoredImage
{
    /** @return string the stored path, e.g. 'categories/<uuid>.webp' */
    public static function store(UploadedFile $file, string $folder, int $quality = 85): string
    {
        $path = trim($folder, '/') . '/' . Str::uuid() . '.webp';

        $encoded = Image::decodePath($file->getRealPath())->encode(new WebpEncoder(quality: $quality));

        Storage::disk('public')->put($path, (string) $encoded);

        return $path;
    }

    /** Removes a stored photo; a missing file (or none) is not an error. */
    public static function delete(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
