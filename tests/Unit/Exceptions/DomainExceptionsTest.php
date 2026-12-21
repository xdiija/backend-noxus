<?php

namespace Tests\Unit\Exceptions;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\User\InvalidPasswordChangeException;
use PHPUnit\Framework\TestCase;

class DomainExceptionsTest extends TestCase
{
    public function test_business_rule_exception_defaults_to_422(): void
    {
        $e = new BusinessRuleException('Regra violada');

        $this->assertSame('Regra violada', $e->getMessage());
        $this->assertSame(422, $e->getStatusCode());
    }

    public function test_business_rule_exception_accepts_custom_status(): void
    {
        $this->assertSame(409, (new BusinessRuleException('Conflito', 409))->getStatusCode());
    }

    public function test_invalid_password_change_exception_carries_the_field(): void
    {
        $e = new InvalidPasswordChangeException('current_password', 'Senha atual incorreta.');

        $this->assertSame('current_password', $e->field);
        $this->assertSame('Senha atual incorreta.', $e->getMessage());
    }
}
