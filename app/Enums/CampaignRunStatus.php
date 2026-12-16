<?php

namespace App\Enums;

/** One yearly execution of a campaign. */
enum CampaignRunStatus: string
{
    case Scheduled = 'scheduled';
    // The send time came while WhatsApp was not connected: nothing was created.
    case NoIntegration = 'no_integration';
    case Preparing = 'preparing';
    case Sending = 'sending';
    case Paused = 'paused';
    // Every message has left the queue.
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    // The holiday ended before the run could start.
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Planlaşdırılıb',
            self::NoIntegration => 'İnteqrasiya yoxdur',
            self::Preparing => 'Hazırlanır',
            self::Sending => 'Göndərilir',
            self::Paused => 'Dayandırılıb',
            self::Completed => 'Tamamlandı',
            self::Cancelled => 'Ləğv edildi',
            self::Expired => 'Vaxtı keçib',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Scheduled, self::Preparing, self::Sending => 'info',
            self::Completed => 'on',
            self::NoIntegration, self::Paused, self::Expired => 'warn',
            self::Cancelled => 'off',
        };
    }

    /** Not finished yet: it may still send. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Scheduled, self::NoIntegration, self::Preparing, self::Sending, self::Paused], true);
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return array_map(fn (self $status) => $status->value, array_filter(self::cases(), fn (self $status) => $status->isOpen()));
    }
}
