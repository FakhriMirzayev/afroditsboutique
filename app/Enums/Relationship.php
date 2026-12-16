<?php

namespace App\Enums;

/** Who the special day belongs to, seen from the customer. */
enum Relationship: string
{
    case Mother = 'mother';
    case Father = 'father';
    case Wife = 'wife';
    case Husband = 'husband';
    case Partner = 'partner';
    case Child = 'child';
    case Sibling = 'sibling';
    case Friend = 'friend';
    case Colleague = 'colleague';
    case Myself = 'self';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Mother => 'Ana',
            self::Father => 'Ata',
            self::Wife => 'Həyat yoldaşı (xanım)',
            self::Husband => 'Həyat yoldaşı (bəy)',
            self::Partner => 'Sevgili',
            self::Child => 'Övlad',
            self::Sibling => 'Bacı / qardaş',
            self::Friend => 'Dost',
            self::Colleague => 'Həmkar',
            self::Myself => 'Özü',
            self::Other => 'Digər',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
