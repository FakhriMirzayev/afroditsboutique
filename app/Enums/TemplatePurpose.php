<?php

namespace App\Enums;

/** What a template is written for; decides which variables it may use. */
enum TemplatePurpose: string
{
    case Campaign = 'campaign';
    case Reminder = 'reminder';

    public function label(): string
    {
        return match ($this) {
            self::Campaign => 'Bayram kampaniyası',
            self::Reminder => 'Xüsusi gün xatırlatması',
        };
    }

    /** The consent a message of this kind needs. */
    public function consent(): ConsentPurpose
    {
        return match ($this) {
            self::Campaign => ConsentPurpose::Marketing,
            self::Reminder => ConsentPurpose::EventReminders,
        };
    }
}
