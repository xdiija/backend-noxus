<?php

namespace Tests\Unit\Helpers;

use App\Helpers\CnpjHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CnpjHelperTest extends TestCase
{
    #[DataProvider('validCnpjs')]
    public function test_accepts_valid_cnpj(string $cnpj): void
    {
        $this->assertTrue(CnpjHelper::isValid($cnpj));
    }

    public static function validCnpjs(): array
    {
        return [
            'somente dígitos' => ['11222333000181'],
            'com máscara' => ['11.222.333/0001-81'],
            'outro CNPJ válido' => ['11.622.222/0001-62'],
        ];
    }

    #[DataProvider('invalidCnpjs')]
    public function test_rejects_invalid_cnpj(string $cnpj): void
    {
        $this->assertFalse(CnpjHelper::isValid($cnpj));
    }

    public static function invalidCnpjs(): array
    {
        return [
            'vazio' => [''],
            'curto demais' => ['1122233300018'],
            'longo demais' => ['112223330001810'],
            'todos os dígitos iguais' => ['00.000.000/0000-00'],
            'primeiro dígito verificador errado' => ['11.222.333/0001-91'],
            'segundo dígito verificador errado' => ['11.222.333/0001-82'],
        ];
    }

    public function test_sanitize_keeps_only_digits(): void
    {
        $this->assertSame('11222333000181', CnpjHelper::sanitize('11.222.333/0001-81'));
    }

    public function test_sanitize_handles_null(): void
    {
        $this->assertSame('', CnpjHelper::sanitize(null));
    }
}
