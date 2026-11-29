<?php

namespace Tests\Unit\Models;

use App\Models\Adoption;
use App\Models\AdoptionFollowUp;
use App\Models\Animal;
use App\Models\AnimalFosterHome;
use App\Models\AnimalImage;
use App\Models\AnimalMedication;
use App\Models\AnimalStatusHistory;
use App\Models\AnimalVaccine;
use App\Models\FosterHome;
use App\Models\HealthRecord;
use App\Models\Rescue;
use App\Models\Surgery;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Relações "filho → pai" dos registros ligados a um animal/adoção/lar.
 * Montar a relação não consulta o banco: verifica-se o tipo, o model
 * relacionado e a chave estrangeira usada.
 */
class RelationshipsTest extends TestCase
{
    #[DataProvider('belongsTo')]
    public function test_child_records_belong_to_their_parent(string $model, string $relation, string $related, string $foreignKey): void
    {
        $instance = (new $model)->{$relation}();

        $this->assertInstanceOf(BelongsTo::class, $instance);
        $this->assertInstanceOf($related, $instance->getRelated());
        $this->assertSame($foreignKey, $instance->getForeignKeyName());
    }

    public static function belongsTo(): array
    {
        return [
            'resgate → animal' => [Rescue::class, 'animal', Animal::class, 'animal_id'],
            'cirurgia → animal' => [Surgery::class, 'animal', Animal::class, 'animal_id'],
            'prontuário → animal' => [HealthRecord::class, 'animal', Animal::class, 'animal_id'],
            'vacina aplicada → animal' => [AnimalVaccine::class, 'animal', Animal::class, 'animal_id'],
            'tratamento → animal' => [AnimalMedication::class, 'animal', Animal::class, 'animal_id'],
            'foto → animal' => [AnimalImage::class, 'animal', Animal::class, 'animal_id'],
            'histórico de status → animal' => [AnimalStatusHistory::class, 'animal', Animal::class, 'animal_id'],
            'estadia em lar → lar temporário' => [AnimalFosterHome::class, 'fosterHome', FosterHome::class, 'foster_home_id'],
            'acompanhamento → adoção' => [AdoptionFollowUp::class, 'adoption', Adoption::class, 'adoption_id'],
        ];
    }
}
