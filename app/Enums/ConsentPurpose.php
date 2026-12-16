<?php

namespace App\Enums;

enum ConsentPurpose: string
{
    // Reminders before the customer's own special days.
    case EventReminders = 'event_reminders';
    // Campaigns and offers.
    case Marketing = 'marketing';
    // Messages about an order the customer placed.
    case Transactional = 'transactional';

    public function label(): string
    {
        return match ($this) {
            self::EventReminders => 'Xüsusi gün xatırlatmaları',
            self::Marketing => 'Kampaniya və təkliflər',
            self::Transactional => 'Sifariş bildirişləri',
        };
    }
}
