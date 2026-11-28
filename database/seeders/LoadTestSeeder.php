<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Massa de dados dos testes de carga (k6): uma organização própria, um
 * usuário Admin dedicado e N animais com espécie, raça, porte, status e
 * etiquetas variados.
 *
 *   php artisan db:seed --class=LoadTestSeeder
 *
 * Variáveis (opcionais): LOADTEST_ANIMALS (padrão 2000),
 * LOADTEST_EMAIL (padrão k6@noxus.local), LOADTEST_PASSWORD (padrão k6-carga-123).
 *
 * Reexecutar REINICIA a organização de carga: apaga os animais (inclusive os
 * criados pelos scripts do k6) e recria a massa, para que toda execução dos
 * testes parta do mesmo estado. Nenhum dado de outra organização é tocado.
 *
 * Depende dos dados base (perfis, menus, lookups) do DatabaseSeeder.
 */
class LoadTestSeeder extends Seeder
{
    public const ORG_TAX_ID = '44667000000115';

    private const CHUNK = 500;

    private const NAMES = [
        'Rex', 'Luna', 'Thor', 'Mel', 'Bidu', 'Pipoca', 'Nina', 'Bob', 'Amora', 'Fred',
        'Belinha', 'Simba', 'Lola', 'Toby', 'Pandora', 'Zeus', 'Cacau', 'Max', 'Mia', 'Paçoca',
    ];

    private const COLORS = ['Caramelo', 'Preto', 'Branco', 'Tigrado', 'Rajado', 'Cinza', 'Malhado', 'Marrom'];

    public function run(): void
    {
        $total = (int) env('LOADTEST_ANIMALS', 2000);
        $email = env('LOADTEST_EMAIL', 'k6@noxus.local');
        $password = env('LOADTEST_PASSWORD', 'k6-carga-123');

        $lookups = $this->lookups();

        DB::transaction(function () use ($total, $email, $password, $lookups) {
            $org = Organization::updateOrCreate(
                ['tax_id' => self::ORG_TAX_ID],
                ['name' => 'ONG Teste de Carga (k6)'],
            );

            User::updateOrCreate(
                ['email' => $email],
                [
                    'organization_id' => $org->id,
                    'name' => 'Usuário k6',
                    'password' => bcrypt($password),
                    'status' => 1,
                    'role_id' => Role::ADMIN_ROLE,
                ],
            );

            $this->resetAnimals($org->id);
            $this->insertAnimals($org->id, $total, $lookups);
        });

        User::forgetUserPermissionsCache();

        $this->command?->info("Carga: {$total} animais na organização '".self::ORG_TAX_ID."', login {$email}.");
    }

    private function lookups(): array
    {
        if (! DB::table('roles')->where('id', Role::ADMIN_ROLE)->exists()
            || ! DB::table('menus')->where('route', '/animals')->exists()) {
            throw new RuntimeException('Rode o DatabaseSeeder antes (perfis, menus e permissões).');
        }

        $species = DB::table('species')->pluck('id')->all();
        $sizes = DB::table('animal_sizes')->whereNull('organization_id')->pluck('id')->all();
        // Óbito fica de fora: animais "vivos" são o caso de uso normal.
        $statuses = DB::table('animal_statuses')->whereNull('organization_id')
            ->where('name', '!=', 'Óbito')->pluck('id')->all();
        $breeds = DB::table('breeds')->whereNull('organization_id')->get(['id', 'species_id'])
            ->groupBy('species_id')->map(fn ($rows) => $rows->pluck('id')->all())->all();
        $tags = DB::table('tags')->whereNull('organization_id')->pluck('id')->all();

        if (! $species || ! $sizes || ! $statuses) {
            throw new RuntimeException('Lookups ausentes: rode o DefaultLookupsSeeder antes.');
        }

        return compact('species', 'sizes', 'statuses', 'breeds', 'tags');
    }

    private function resetAnimals(int $orgId): void
    {
        // adoptions.animal_id não tem ON DELETE CASCADE; o resto (resgate,
        // saúde, etiquetas, histórico, estadias) cai em cascata com o animal.
        DB::table('adoptions')->where('organization_id', $orgId)->delete();
        DB::table('animals')->where('organization_id', $orgId)->delete();
    }

    private function insertAnimals(int $orgId, int $total, array $lookups): void
    {
        mt_srand(42); // massa determinística: mesma distribuição a cada execução
        $now = now();

        for ($offset = 0; $offset < $total; $offset += self::CHUNK) {
            $rows = [];

            for ($i = $offset; $i < min($offset + self::CHUNK, $total); $i++) {
                $speciesId = $this->pick($lookups['species']);
                $breeds = $lookups['breeds'][$speciesId] ?? [];
                $neutered = mt_rand(0, 1) === 1;

                $rows[] = [
                    'organization_id' => $orgId,
                    'name' => self::NAMES[$i % count(self::NAMES)].' '.($i + 1),
                    'species_id' => $speciesId,
                    'breed_id' => $breeds && mt_rand(0, 2) > 0 ? $this->pick($breeds) : null,
                    'sex' => mt_rand(0, 1) ? 'M' : 'F',
                    'estimated_birth_date' => $now->copy()->subDays(mt_rand(60, 4000))->toDateString(),
                    'birth_date_is_estimated' => true,
                    'size_id' => $this->pick($lookups['sizes']),
                    'color' => $this->pick(self::COLORS),
                    'microchip' => sprintf('K6%013d', $i + 1),
                    'neutered' => $neutered,
                    'neuter_date' => $neutered ? $now->copy()->subDays(mt_rand(1, 50))->toDateString() : null,
                    'status_id' => $this->pick($lookups['statuses']),
                    'notes' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('animals')->insert($rows);
        }

        $this->attachTags($orgId, $lookups['tags']);
    }

    /** ~1/3 dos animais recebe de 1 a 2 etiquetas. */
    private function attachTags(int $orgId, array $tags): void
    {
        if (! $tags) {
            return;
        }

        DB::table('animals')->where('organization_id', $orgId)->orderBy('id')
            ->chunkById(self::CHUNK, function ($animals) use ($tags) {
                $pivot = [];

                foreach ($animals as $animal) {
                    if (mt_rand(0, 2) !== 0) {
                        continue;
                    }

                    foreach (array_unique([$this->pick($tags), $this->pick($tags)]) as $tagId) {
                        $pivot[] = ['animal_id' => $animal->id, 'tag_id' => $tagId];
                    }
                }

                DB::table('animal_tags')->insert($pivot);
            });
    }

    private function pick(array $values): mixed
    {
        return $values[mt_rand(0, count($values) - 1)];
    }
}
