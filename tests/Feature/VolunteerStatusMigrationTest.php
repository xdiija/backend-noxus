<?php

namespace Tests\Feature;

use App\Models\Organization;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * nxb-92: a migration de dados que leva o voluntário inativo de 0 para 2
 * (Status::INACTIVE). Roda o `up`/`down` de novo sobre linhas montadas com os
 * valores antigos e compara cada linha inteira antes e depois.
 */
class VolunteerStatusMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_26_000001_convert_volunteer_inactive_status.php';

    #[TestDox('VOL-01 a migration grava 2 nos voluntários com 0, mantém 1 e não muda outra coluna')]
    public function test_vol_01_up_converts_zero_to_two_and_keeps_everything_else(): void
    {
        $inactive = $this->insertVolunteer('Ana', 0);
        $active = $this->insertVolunteer('Rui', 1);
        $before = $this->rows();

        $this->migration()->up();

        $after = $this->rows();
        $this->assertSame(2, (int) $after[$inactive]['status']);
        $this->assertSame(1, (int) $after[$active]['status']);
        $this->assertSame($this->withoutStatus($before), $this->withoutStatus($after));
    }

    #[TestDox('VOL-02 revertida, a migration grava 0 nos voluntários com 2 e mantém 1')]
    public function test_vol_02_down_converts_two_back_to_zero(): void
    {
        $inactive = $this->insertVolunteer('Ana', 2);
        $active = $this->insertVolunteer('Rui', 1);

        $this->migration()->down();

        $after = $this->rows();
        $this->assertSame(0, (int) $after[$inactive]['status']);
        $this->assertSame(1, (int) $after[$active]['status']);
    }

    private function migration(): Migration
    {
        return require base_path(self::MIGRATION);
    }

    private function insertVolunteer(string $name, int $status): int
    {
        $org = Organization::create(['name' => 'Org '.Str::random(6), 'tax_id' => (string) Str::uuid()]);

        return DB::table('volunteers')->insertGetId([
            'organization_id' => $org->id,
            'name' => $name,
            'email' => strtolower($name).'@example.com',
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(): array
    {
        return DB::table('volunteers')->get()
            ->mapWithKeys(fn ($row) => [$row->id => (array) $row])
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function withoutStatus(array $rows): array
    {
        return array_map(function ($row) {
            unset($row['status']);

            return $row;
        }, $rows);
    }
}
