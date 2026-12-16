<?php

namespace App\Enums;

/** A template's review status at Meta ("draft" = not sent to Meta yet). */
enum TemplateStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Paused = 'paused';
    case Disabled = 'disabled';
    case Flagged = 'flagged';
    case InAppeal = 'in_appeal';
    case Deleted = 'deleted';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Qaralama',
            self::Pending => 'Meta yoxlayır',
            self::Approved => 'Təsdiqlənib',
            self::Rejected => 'Rədd edilib',
            self::Paused => 'Meta dayandırıb',
            self::Disabled => 'Meta söndürüb',
            self::Flagged => 'Keyfiyyət xəbərdarlığı',
            self::InAppeal => 'Apellyasiyada',
            self::Deleted => 'Meta-da silinib',
            self::Other => 'Digər',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Approved => 'on',
            self::Draft, self::Pending, self::InAppeal => 'info',
            self::Flagged, self::Paused, self::Other => 'warn',
            self::Rejected, self::Disabled, self::Deleted => 'blocked',
        };
    }

    /** Messages can be sent with it. */
    public function isUsable(): bool
    {
        return $this === self::Approved || $this === self::Flagged;
    }

    /** Its text can still be changed (Meta has not approved it). */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Rejected;
    }

    public static function fromMeta(?string $status): self
    {
        return match (strtoupper((string) $status)) {
            'APPROVED', 'REINSTATED' => self::Approved,
            'PENDING', 'IN_REVIEW' => self::Pending,
            'REJECTED' => self::Rejected,
            'PAUSED' => self::Paused,
            'DISABLED' => self::Disabled,
            'FLAGGED' => self::Flagged,
            'IN_APPEAL', 'APPEAL_REQUESTED' => self::InAppeal,
            'DELETED', 'PENDING_DELETION' => self::Deleted,
            default => self::Other,
        };
    }

    /** @return list<string> */
    public static function usableValues(): array
    {
        return [self::Approved->value, self::Flagged->value];
    }
}
