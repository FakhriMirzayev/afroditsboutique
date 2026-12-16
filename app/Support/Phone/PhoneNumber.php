<?php

namespace App\Support\Phone;

use JsonSerializable;
use Stringable;

/**
 * An Azerbaijani mobile number, normalised to E.164 (+994XXXXXXXXX).
 *
 * The single place where phone input is interpreted: checkout, admin forms,
 * CRM search and the WhatsApp webhook (Meta sends numbers without "+") all
 * go through parse(). Accepted inputs, after removing spaces, brackets and
 * dashes:
 *
 *   +994501234567 / 00994501234567 / 994501234567
 *   0501234567    / 501234567
 *
 * The first two national digits must be one of crm.phone.mobile_prefixes.
 */
final class PhoneNumber implements JsonSerializable, Stringable
{
    private const COUNTRY_CODE = '994';

    /** @param string $national the 9 national digits, e.g. 501234567 */
    private function __construct(private readonly string $national)
    {
    }

    /** @throws InvalidPhoneNumber */
    public static function parse(?string $input): self
    {
        $number = self::tryParse($input);

        if ($number === null) {
            throw InvalidPhoneNumber::for($input);
        }

        return $number;
    }

    public static function tryParse(?string $input): ?self
    {
        $input = trim((string) $input);

        if ($input === '' || strlen($input) > 40) {
            return null;
        }

        $international = str_starts_with($input, '+');
        $digits = preg_replace('/\D+/', '', $input);

        if (! $international && str_starts_with($digits, '00')) {
            $international = true;
            $digits = substr($digits, 2);
        }

        if ($international) {
            // "+..." or "00...": only +994 followed by exactly 9 digits.
            $national = (strlen($digits) === 12 && str_starts_with($digits, self::COUNTRY_CODE))
                ? substr($digits, 3)
                : null;
        } else {
            $national = match (true) {
                strlen($digits) === 12 && str_starts_with($digits, self::COUNTRY_CODE) => substr($digits, 3),
                strlen($digits) === 10 && str_starts_with($digits, '0') => substr($digits, 1),
                strlen($digits) === 9 => $digits,
                default => null,
            };
        }

        if ($national === null || ! in_array(substr($national, 0, 2), self::mobilePrefixes(), true)) {
            return null;
        }

        return new self($national);
    }

    public static function isValid(?string $input): bool
    {
        return self::tryParse($input) !== null;
    }

    /** +994501234567 - stored, compared and sent to providers. */
    public function e164(): string
    {
        return '+' . self::COUNTRY_CODE . $this->national;
    }

    /** 994501234567 - the form WhatsApp Cloud API uses (wa_id). */
    public function digits(): string
    {
        return self::COUNTRY_CODE . $this->national;
    }

    /** +994 50 123 45 67 */
    public function formatted(): string
    {
        $n = $this->national;

        return sprintf('+994 %s %s %s %s', substr($n, 0, 2), substr($n, 2, 3), substr($n, 5, 2), substr($n, 7, 2));
    }

    /** +994 50 ••• •• 67 - for lists, where the full number is not needed. */
    public function masked(): string
    {
        return sprintf('+994 %s ••• •• %s', substr($this->national, 0, 2), substr($this->national, 7, 2));
    }

    public function equals(self $other): bool
    {
        return $this->national === $other->national;
    }

    public function __toString(): string
    {
        return $this->e164();
    }

    public function jsonSerialize(): string
    {
        return $this->e164();
    }

    /** @return list<string> */
    private static function mobilePrefixes(): array
    {
        return array_map('strval', config('crm.phone.mobile_prefixes', []));
    }
}
