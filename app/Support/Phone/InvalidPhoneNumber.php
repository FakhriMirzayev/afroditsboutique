<?php

namespace App\Support\Phone;

use InvalidArgumentException;

class InvalidPhoneNumber extends InvalidArgumentException
{
    public static function for(?string $input): self
    {
        return new self('Telefon nömrəsi düzgün formatda deyil.');
    }
}
