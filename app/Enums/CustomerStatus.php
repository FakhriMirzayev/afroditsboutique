<?php

namespace App\Enums;

enum CustomerStatus: string
{
    case Active = 'active';
    // Orders are still accepted, but no message is ever sent.
    case Blocked = 'blocked';
    // Personal data removed; the row stays so orders keep their history.
    case Anonymized = 'anonymized';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktiv',
            self::Blocked => 'Bloklanıb',
            self::Anonymized => 'Anonimləşdirilib',
        };
    }
}
