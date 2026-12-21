<?php

namespace Tests\Unit\Helpers;

use App\Helpers\PhoneHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneHelperTest extends TestCase
{
    #[DataProvider('validPhones')]
    public function test_accepts_valid_phone(string $phone): void
    {
        $this->assertTrue(PhoneHelper::isValid($phone));
    }

    public static function validPhones(): array
    {
        return [
            'celular (11 dígitos)' => ['11987654321'],
            'celular com máscara' => ['(11) 98765-4321'],
            'fixo (10 dígitos)' => ['1133334444'],
            'fixo com máscara' => ['(85) 3333-4444'],
        ];
    }

    #[DataProvider('invalidPhones')]
    public function test_rejects_invalid_phone(string $phone): void
    {
        $this->assertFalse(PhoneHelper::isValid($phone));
    }

    public static function invalidPhones(): array
    {
        return [
            'vazio' => [''],
            'curto demais' => ['119876543'],
            'longo demais' => ['119876543210'],
            'DDD começando com zero' => ['01987654321'],
            'celular sem o 9' => ['11887654321'],
        ];
    }

    public function test_sanitize_removes_non_digits(): void
    {
        $this->assertSame('11987654321', PhoneHelper::sanitize('+(11) 98765-4321'));
        $this->assertSame('', PhoneHelper::sanitize(null));
    }
}
