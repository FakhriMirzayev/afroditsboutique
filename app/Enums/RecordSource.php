<?php

namespace App\Enums;

/** Where a customer or customer event came from. */
enum RecordSource: string
{
    case Checkout = 'checkout';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Checkout => 'Sifariş zamanı',
            self::Admin => 'Admin paneldən',
        };
    }
}
