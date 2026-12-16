<?php

namespace App\Enums;

/**
 * Where the value of a template variable ({{1}}, {{2}} ...) comes from when a
 * message is sent. Values come from the CRM or from the campaign - never
 * invented by the application.
 */
enum VariableSource: string
{
    case CustomerName = 'customer_name';
    case ShopName = 'shop_name';
    // Campaigns
    case HolidayName = 'holiday_name';
    case HolidayDate = 'holiday_date';
    case CampaignText = 'campaign_text';
    case CampaignLink = 'campaign_link';
    // Reminders
    case RecipientName = 'recipient_name';
    case EventName = 'event_name';
    case EventDate = 'event_date';
    case DaysLeft = 'days_left';

    public function label(): string
    {
        return match ($this) {
            self::CustomerName => 'Müştərinin adı',
            self::ShopName => 'Mağazanın adı',
            self::HolidayName => 'Bayramın adı',
            self::HolidayDate => 'Bayramın tarixi (məs. «8 mart»)',
            self::CampaignText => 'Kampaniyada yazılan mətn',
            self::CampaignLink => 'Kampaniyanın linki (məhsul və ya ünvan)',
            self::RecipientName => 'Kimin günüdür (ad)',
            self::EventName => 'Münasibət (məs. «Ad günü»)',
            self::EventDate => 'Xüsusi günün tarixi (məs. «25 oktyabr»)',
            self::DaysLeft => 'Neçə gün qalıb (məs. «3 gün sonra», «sabah»)',
        };
    }

    /** @return list<self> */
    public static function for(TemplatePurpose $purpose): array
    {
        return match ($purpose) {
            TemplatePurpose::Campaign => [self::CustomerName, self::ShopName, self::HolidayName, self::HolidayDate, self::CampaignText, self::CampaignLink],
            TemplatePurpose::Reminder => [self::CustomerName, self::ShopName, self::RecipientName, self::EventName, self::EventDate, self::DaysLeft],
        };
    }
}
