<?php

namespace App\Enums;

/** Meta's template category; holiday greetings and offers are marketing. */
enum TemplateCategory: string
{
    case Marketing = 'marketing';
    case Utility = 'utility';

    public function label(): string
    {
        return match ($this) {
            self::Marketing => 'Marketinq',
            self::Utility => 'Xidməti',
        };
    }

    public function metaValue(): string
    {
        return strtoupper($this->value);
    }
}
