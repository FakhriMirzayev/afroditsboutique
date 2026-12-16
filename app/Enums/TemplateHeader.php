<?php

namespace App\Enums;

enum TemplateHeader: string
{
    case None = 'none';
    case Text = 'text';
    case Image = 'image';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Başlıq yoxdur',
            self::Text => 'Mətn',
            self::Image => 'Şəkil',
        };
    }
}
