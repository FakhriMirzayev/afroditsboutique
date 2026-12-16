<?php

namespace App\Enums;

enum AdminRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Manager = 'manager';
    case Receptionist = 'receptionist';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Sahibkar',
            self::Admin => 'Administrator',
            self::Manager => 'Menecer',
            self::Receptionist => 'Operator',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
