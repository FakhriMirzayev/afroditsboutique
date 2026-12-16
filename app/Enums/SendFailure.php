<?php

namespace App\Enums;

/** Why a send attempt did not succeed, and so what happens next. */
enum SendFailure: string
{
    // Network error, Meta overloaded, rate limit: retried later.
    case Transient = 'transient';
    // The person stopped marketing messages in WhatsApp (131050).
    case OptedOut = 'opted_out';
    // Meta limits messages to this person (131049, 131056).
    case RecipientLimit = 'recipient_limit';
    // Not a WhatsApp number (131026).
    case Unreachable = 'unreachable';
    // The template or its parameters were refused: fix the template.
    case Template = 'template';
    // Token, permissions or account: all sending stops.
    case Account = 'account';
    // Any other refusal of this one message.
    case Permanent = 'permanent';
    // The request may or may not have reached Meta: never sent again.
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Transient => 'Müvəqqəti xəta',
            self::OptedOut => 'Alıcı imtina edib',
            self::RecipientLimit => 'Alıcıya limit',
            self::Unreachable => 'Alıcıya çatmır',
            self::Template => 'Şablon xətası',
            self::Account => 'Hesab və ya token xətası',
            self::Permanent => 'Rədd edildi',
            self::Unknown => 'Nəticə bilinmir',
        };
    }

    public function isRetryable(): bool
    {
        return $this === self::Transient;
    }
}
