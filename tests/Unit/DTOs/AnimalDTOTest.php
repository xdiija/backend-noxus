<?php

namespace Tests\Unit\DTOs;

use App\DTOs\Animal\AnimalDTO;
use App\Http\Requests\Animal\StoreUpdateAnimalRequest;
use PHPUnit\Framework\TestCase;

/**
 * O FormRequest é substituído por um mock: o teste controla exatamente o que
 * `validated()` devolve, sem passar por HTTP, validação ou banco de dados.
 */
class AnimalDTOTest extends TestCase
{
    public function test_from_request_casts_and_fills_every_field(): void
    {
        $dto = AnimalDTO::fromRequest($this->requestReturning([
            'name' => 'Rex',
            'species_id' => '1',
            'breed_id' => '7',
            'sex' => 'M',
            'estimated_birth_date' => '2024-01-10',
            'birth_date_is_estimated' => 1,
            'size_id' => '2',
            'color' => 'Caramelo',
            'microchip' => '900123456789',
            'neutered' => 1,
            'neuter_date' => '2025-03-01',
            'status_id' => '3',
            'notes' => 'Dócil',
            'tags' => [1, 2],
            'rescue' => ['rescue_date' => '2025-01-01'],
        ]));

        $this->assertSame('Rex', $dto->name);
        $this->assertSame(1, $dto->species_id);
        $this->assertSame(7, $dto->breed_id);
        $this->assertSame(2, $dto->size_id);
        $this->assertSame(3, $dto->status_id);
        $this->assertTrue($dto->birth_date_is_estimated);
        $this->assertTrue($dto->neutered);
        $this->assertSame([1, 2], $dto->tags);
        $this->assertSame(['rescue_date' => '2025-01-01'], $dto->rescue);
    }

    public function test_from_request_defaults_optional_fields_to_null(): void
    {
        $dto = AnimalDTO::fromRequest($this->requestReturning($this->minimalData()));

        $this->assertNull($dto->breed_id);
        $this->assertNull($dto->sex);
        $this->assertNull($dto->estimated_birth_date);
        $this->assertNull($dto->color);
        $this->assertNull($dto->microchip);
        $this->assertNull($dto->neuter_date);
        $this->assertNull($dto->notes);
        $this->assertNull($dto->tags, 'tags nulas = não mexer nas etiquetas');
        $this->assertNull($dto->rescue);
    }

    public function test_to_array_excludes_tags_rescue_and_organization(): void
    {
        $array = AnimalDTO::fromRequest($this->requestReturning(
            $this->minimalData() + ['tags' => [1], 'rescue' => ['rescue_date' => '2025-01-01']]
        ))->toArray();

        $this->assertArrayNotHasKey('tags', $array);
        $this->assertArrayNotHasKey('rescue', $array);
        $this->assertArrayNotHasKey('organization_id', $array);
        $this->assertSame('Rex', $array['name']);
    }

    public function test_to_array_keeps_neuter_date_when_neutered(): void
    {
        $array = AnimalDTO::fromRequest($this->requestReturning(
            ['neutered' => true, 'neuter_date' => '2025-03-01'] + $this->minimalData()
        ))->toArray();

        $this->assertSame('2025-03-01', $array['neuter_date']);
    }

    public function test_to_array_discards_neuter_date_when_not_neutered(): void
    {
        $array = AnimalDTO::fromRequest($this->requestReturning(
            ['neutered' => false, 'neuter_date' => '2025-03-01'] + $this->minimalData()
        ))->toArray();

        $this->assertNull($array['neuter_date']);
    }

    private function minimalData(): array
    {
        return [
            'name' => 'Rex',
            'species_id' => 1,
            'birth_date_is_estimated' => false,
            'size_id' => 1,
            'neutered' => false,
            'status_id' => 1,
        ];
    }

    private function requestReturning(array $validated): StoreUpdateAnimalRequest
    {
        $request = $this->createMock(StoreUpdateAnimalRequest::class);
        // expects()->method(): o Request do Laravel já tem um método method()
        // (verbo HTTP), que esconde o $mock->method() do PHPUnit.
        $request->expects($this->once())->method('validated')->willReturn($validated);

        return $request;
    }
}
