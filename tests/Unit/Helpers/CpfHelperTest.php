<?php

namespace Tests\Unit\Helpers;

use App\Helpers\CpfHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CpfHelperTest extends TestCase
{
    #[DataProvider('validCpfs')]
    public function test_accepts_valid_cpf(string $cpf): void
    {
        $this->assertTrue(CpfHelper::isValid($cpf));
    }

    public static function validCpfs(): array
    {
        return [
            'somente dígitos' => ['52998224725'],
            'com máscara' => ['529.982.247-25'],
            'outro CPF válido' => ['111.444.777-35'],
        ];
    }

    #[DataProvider('invalidCpfs')]
    public function test_rejects_invalid_cpf(string $cpf): void
    {
        $this->assertFalse(CpfHelper::isValid($cpf));
    }

    public static function invalidCpfs(): array
    {
        return [
            'vazio' => [''],
            'curto demais' => ['5299822472'],
            'longo demais' => ['529982247250'],
            'todos os dígitos iguais' => ['111.111.111-11'],
            'primeiro dígito verificador errado' => ['529.982.247-15'],
            'segundo dígito verificador errado' => ['529.982.247-24'],
            'letras' => ['abc.def.ghi-jk'],
        ];
    }

    public function test_sanitize_keeps_only_digits(): void
    {
        $this->assertSame('52998224725', CpfHelper::sanitize('529.982.247-25'));
        $this->assertSame('123', CpfHelper::sanitize(' 1a2b3 '));
    }

    public function test_sanitize_handles_null(): void
    {
        $this->assertSame('', CpfHelper::sanitize(null));
    }
}
