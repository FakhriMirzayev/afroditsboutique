<?php

namespace App\Enums;

enum ConsentSource: string
{
    case Checkout = 'checkout';
    case Admin = 'admin';
    case WhatsAppStop = 'whatsapp_stop';
    case WhatsAppButton = 'whatsapp_button';
    case UnsubscribeLink = 'unsubscribe_link';
    // The person turned off marketing messages in WhatsApp itself
    // (user_preferences webhook, or Meta's error 131050).
    case WhatsAppPreferences = 'whatsapp_preferences';

    public function label(): string
    {
        return match ($this) {
            self::Checkout => 'Sifariş formu',
            self::Admin => 'Admin',
            self::WhatsAppStop => 'WhatsApp "STOP" mesajı',
            self::WhatsAppButton => 'WhatsApp düyməsi',
            self::UnsubscribeLink => 'Abunəlikdən çıxma linki',
            self::WhatsAppPreferences => 'WhatsApp ayarlarında dayandırdı',
        };
    }
}
