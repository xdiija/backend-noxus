<?php

namespace Tests\Unit\Rules;

use App\Rules\CnpjRule;
use App\Rules\CpfRule;
use App\Rules\PhoneRule;
use Illuminate\Contracts\Validation\ValidationRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * As Rules delegam para os Helpers e só chamam $fail quando o valor é
 * inválido. O $fail é substituído por uma closure que registra as mensagens.
 */
class DocumentAndPhoneRulesTest extends TestCase
{
    #[DataProvider('validValues')]
    public function test_valid_value_does_not_fail(ValidationRule $rule, string $value): void
    {
        $this->assertSame([], $this->run_rule($rule, 'campo', $value));
    }

    public static function validValues(): array
    {
        return [
            'CPF' => [new CpfRule, '529.982.247-25'],
            'CNPJ' => [new CnpjRule, '11.222.333/0001-81'],
            'telefone' => [new PhoneRule, '(11) 98765-4321'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_value_fails_with_attribute_in_message(ValidationRule $rule, string $attribute, string $value): void
    {
        $this->assertSame(
            ["O campo {$attribute} é inválido."],
            $this->run_rule($rule, $attribute, $value)
        );
    }

    public static function invalidValues(): array
    {
        return [
            'CPF' => [new CpfRule, 'cpf', '111.111.111-11'],
            'CNPJ' => [new CnpjRule, 'tax_id', '11.222.333/0001-00'],
            'telefone' => [new PhoneRule, 'phone', '123'],
        ];
    }

    /** @return string[] mensagens passadas ao $fail */
    private function run_rule(ValidationRule $rule, string $attribute, string $value): array
    {
        $messages = [];
        $rule->validate($attribute, $value, function (string $message) use (&$messages) {
            $messages[] = $message;
        });

        return $messages;
    }
}
