<?php

namespace App\Enums;

enum HolidayDateType: string
{
    // Same month and day every year (8 March).
    case Fixed = 'fixed';
    // The date moves (Novruz, Ramazan, Qurban): entered for each year.
    case Variable = 'variable';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Hər il eyni tarix',
            self::Variable => 'Tarixi hər il dəyişir',
        };
    }
}
