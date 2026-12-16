<?php

namespace App\Enums;

enum CampaignStatus: string
{
    // Being prepared; never sends anything.
    case Draft = 'draft';
    // Sends at its scheduled time every year (or once).
    case Active = 'active';
    // Switched off by an administrator; can be switched on again.
    case Paused = 'paused';
    // A one-time campaign whose only run is over.
    case Finished = 'finished';
    // Deleted: kept only as history.
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Qaralama',
            self::Active => 'Aktiv',
            self::Paused => 'Deaktiv',
            self::Finished => 'Başa çatıb',
            self::Archived => 'Arxivdə',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Active => 'on',
            self::Draft => 'info',
            self::Paused => 'warn',
            self::Finished, self::Archived => 'off',
        };
    }
}
