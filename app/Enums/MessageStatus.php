<?php

namespace App\Enums;

/**
 * Where one WhatsApp message stands.
 *
 *   queued → sending → sent → delivered → read
 *
 * "sent" is written only when Meta accepted the message and returned its
 * wamid; "delivered" and "read" come only from Meta's webhook. The other
 * statuses are final outcomes.
 */
enum MessageStatus: string
{
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';
    // Not sent: a check right before sending said no (consent withdrawn, ...).
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';
    // Not sent before its last moment (e.g. the holiday was over).
    case Expired = 'expired';
    // The process stopped mid-send: it is not known whether Meta got it,
    // so it is never sent again automatically.
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Növbədə',
            self::Sending => 'Göndərilir',
            self::Sent => 'Göndərildi',
            self::Delivered => 'Çatdırıldı',
            self::Read => 'Oxundu',
            self::Failed => 'Uğursuz',
            self::Skipped => 'Ötürüldü',
            self::Cancelled => 'Ləğv edildi',
            self::Expired => 'Vaxtı keçib',
            self::Unknown => 'Naməlum',
        };
    }

    /** CSS modifier of the status chip (crm.css). */
    public function tone(): string
    {
        return match ($this) {
            self::Queued, self::Sending => 'info',
            self::Sent, self::Delivered, self::Read => 'on',
            self::Failed => 'blocked',
            self::Unknown, self::Expired => 'warn',
            self::Skipped, self::Cancelled => 'off',
        };
    }

    /** Position on the main path; statuses only move forward. */
    public function rank(): int
    {
        return match ($this) {
            self::Queued => 0,
            self::Sending => 1,
            self::Sent => 2,
            self::Delivered => 3,
            self::Read => 4,
            default => 5,
        };
    }

    /** Still waiting to be sent (or being sent right now). */
    public function isPending(): bool
    {
        return $this === self::Queued || $this === self::Sending;
    }

    /** Meta accepted it (whatever happened afterwards). */
    public function reachedMeta(): bool
    {
        return in_array($this, [self::Sent, self::Delivered, self::Read], true);
    }

    /** @return list<string> */
    public static function pendingValues(): array
    {
        return [self::Queued->value, self::Sending->value];
    }

    /** @return list<string> */
    public static function acceptedValues(): array
    {
        return [self::Sent->value, self::Delivered->value, self::Read->value];
    }
}
