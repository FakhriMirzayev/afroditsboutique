<?php

namespace App\Enums;

/** Who a campaign is sent to. Everyone in it must have marketing consent. */
enum AudienceType: string
{
    case AllMarketing = 'all_marketing';
    case OrderedBetween = 'ordered_between';
    case OrderedForHoliday = 'ordered_for_holiday';
    case Selected = 'selected';

    public function label(): string
    {
        return match ($this) {
            self::AllMarketing => 'Kampaniya razılığı olan bütün müştərilər',
            self::OrderedBetween => 'Müəyyən tarix aralığında sifariş edənlər',
            self::OrderedForHoliday => 'Əvvəllər bu bayram üçün sifariş edənlər',
            self::Selected => 'Seçilmiş müştərilər',
        };
    }
}
