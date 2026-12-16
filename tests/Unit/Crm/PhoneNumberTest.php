<?php

namespace Tests\Unit\Crm;

use App\Support\Phone\InvalidPhoneNumber;
use App\Support\Phone\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhoneNumberTest extends TestCase
{
    public static function accepted(): array
    {
        return [
            'local with 0' => ['0501234567'],
            'local with spaces' => ['050 123 45 67'],
            'international with brackets' => ['+994 (50) 123-45-67'],
            'country code without plus' => ['994501234567'],
            'double zero prefix' => ['00994501234567'],
            'national digits only' => ['501234567'],
            'already normalised' => ['+994501234567'],
        ];
    }

    #[DataProvider('accepted')]
    public function test_common_formats_normalise_to_e164(string $input): void
    {
        $this->assertSame('+994501234567', PhoneNumber::parse($input)->e164());
    }

    public static function rejected(): array
    {
        return [
            'eight national digits' => ['+99450123456'],
            'baku landline' => ['0121234567'],
            'foreign number' => ['+79161234567'],
            'plus with local zero' => ['+0501234567'],
            'unknown prefix' => ['0401234567'],
            'letters' => ['abc'],
            'empty' => [''],
        ];
    }

    #[DataProvider('rejected')]
    public function test_invalid_numbers_are_rejected(string $input): void
    {
        $this->assertNull(PhoneNumber::tryParse($input));
        $this->assertFalse(PhoneNumber::isValid($input));

        $this->expectException(InvalidPhoneNumber::class);
        PhoneNumber::parse($input);
    }

    public function test_display_forms(): void
    {
        $phone = PhoneNumber::parse('055 987 65 43');

        $this->assertSame('+994559876543', (string) $phone);
        $this->assertSame('994559876543', $phone->digits());
        $this->assertSame('+994 55 987 65 43', $phone->formatted());
        $this->assertSame('+994 55 ••• •• 43', $phone->masked());
        $this->assertTrue($phone->equals(PhoneNumber::parse('+994559876543')));
    }

    public function test_prefixes_come_from_config(): void
    {
        $this->assertNull(PhoneNumber::tryParse('0101234567'));

        config(['crm.phone.mobile_prefixes' => ['10', '50']]);

        $this->assertSame('+994101234567', PhoneNumber::parse('0101234567')->e164());
    }
}
