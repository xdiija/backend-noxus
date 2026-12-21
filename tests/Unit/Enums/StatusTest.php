<?php

namespace Tests\Unit\Enums;

use App\Enums\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StatusTest extends TestCase
{
    #[DataProvider('statuses')]
    public function test_each_status_has_value_and_label(Status $status, int $value, string $label): void
    {
        $this->assertSame($value, $status->value);
        $this->assertSame($label, $status->label());
    }

    public static function statuses(): array
    {
        return [
            'ativo' => [Status::ACTIVE, 1, 'Ativo'],
            'inativo' => [Status::INACTIVE, 2, 'Inativo'],
            'pendente' => [Status::PENDING, 3, 'Pendente'],
            'bloqueado' => [Status::BLOCKED, 4, 'Bloqueado'],
        ];
    }

    public function test_from_value_resolves_the_case(): void
    {
        $this->assertSame(Status::BLOCKED, Status::from(4));
        $this->assertNull(Status::tryFrom(99));
    }
}
