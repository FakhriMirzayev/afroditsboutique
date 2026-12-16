<?php

namespace App\Support;

/** Prices as the storefront shows them: "45 ₼", "45,50 ₼", "1 250 ₼". */
final class Money
{
    private const NBSP = "\u{00A0}";

    public static function format(mixed $amount): string
    {
        $value = round((float) $amount, 2);
        $decimals = abs($value - round($value)) < 0.005 ? 0 : 2;

        return number_format($value, $decimals, ',', self::NBSP) . self::NBSP . '₼';
    }
}
