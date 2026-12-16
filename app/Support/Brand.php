<?php

namespace App\Support;

/**
 * The logo as SVG symbols in public/images/brand/brand.svg, drawn with
 * <use> so it takes the text colour of wherever it sits (ink on ivory,
 * ivory in the footer).
 */
final class Brand
{
    /** Symbol id => [width, height] of its drawing. */
    public const SYMBOLS = [
        'mark' => [2074, 1457],
        'wordmark' => [2077, 821],
        'logo' => [2214, 2282],
    ];

    private static ?string $sprite = null;

    public static function sprite(): string
    {
        if (self::$sprite === null) {
            $path = public_path('images/brand/brand.svg');
            $version = is_file($path) ? (string) filemtime($path) : '1';

            self::$sprite = asset('images/brand/brand.svg') . '?v=' . $version;
        }

        return self::$sprite;
    }
}
