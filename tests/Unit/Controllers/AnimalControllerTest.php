<?php

namespace Tests\Unit\Controllers;

use App\DTOs\Animal\AnimalDTO;
use App\Http\Controllers\AnimalController;
use App\Http\Requests\Animal\ChangeAnimalStatusRequest;
use App\Http\Requests\Animal\StoreUpdateAnimalRequest;
use App\Http\Resources\AnimalResource;
use App\Models\Animal;
use App\Services\AnimalService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * O controller é testado isoladamente: o AnimalService é um mock, então não
 * há banco, rotas nem middlewares. Verifica-se só que o controller repassa os
 * dados certos ao Service e monta a resposta HTTP correta.
 */
class AnimalControllerTest extends TestCase
{
    private AnimalService&MockInterface $service;

    private AnimalController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = Mockery::mock(AnimalService::class);
        $this->controller = new AnimalController($this->service);
    }

    public function test_show_wraps_the_found_animal_in_a_resource(): void
    {
        $animal = new Animal(['name' => 'Rex']);
        $this->service->shouldReceive('find')->once()->with('5')->andReturn($animal);

        $resource = $this->controller->show('5');

        $this->assertInstanceOf(AnimalResource::class, $resource);
        $this->assertSame($animal, $resource->resource);
    }

    public function test_show_propagates_not_found(): void
    {
        $this->service->shouldReceive('find')->once()->with('999')
            ->andThrow(new ModelNotFoundException);

        $this->expectException(ModelNotFoundException::class);

        $this->controller->show('999');
    }

    public function test_store_builds_the_dto_from_the_request_and_delegates_to_the_service(): void
    {
        $created = new Animal(['name' => 'Rex']);
        $this->service->shouldReceive('create')->once()
            ->with(Mockery::on(fn ($dto) => $dto instanceof AnimalDTO
                && $dto->name === 'Rex'
                && $dto->species_id === 1))
            ->andReturn($created);

        $resource = $this->controller->store($this->animalRequest());

        $this->assertSame($created, $resource->resource);
    }

    public function test_update_passes_the_route_id_and_the_dto(): void
    {
        $updated = new Animal(['name' => 'Rex']);
        $this->service->shouldReceive('update')->once()
            ->with('7', Mockery::type(AnimalDTO::class))
            ->andReturn($updated);

        $resource = $this->controller->update($this->animalRequest(), '7');

        $this->assertSame($updated, $resource->resource);
    }

    public function test_destroy_deletes_and_answers_204_without_body(): void
    {
        $this->service->shouldReceive('delete')->once()->with('5');

        $response = $this->controller->destroy('5');

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('', $response->getContent());
    }

    public function test_change_status_casts_the_status_id_and_forwards_the_notes(): void
    {
        $request = $this->createMock(ChangeAnimalStatusRequest::class);
        $request->expects($this->any())->method('input')->willReturnMap([
            ['status_id', null, '3'],
            ['notes', null, 'Foi para lar temporário'],
        ]);

        $animal = new Animal(['name' => 'Rex']);
        $this->service->shouldReceive('changeStatus')->once()->with('5', 3, 'Foi para lar temporário');
        // nxb-92 (STS-02): a resposta passa a ser o AnimalResource relido pelo find().
        $this->service->shouldReceive('find')->once()->with('5')->andReturn($animal);

        $response = $this->controller->changeStatus($request, '5');

        $this->assertInstanceOf(AnimalResource::class, $response);
        $this->assertSame($animal, $response->resource);
    }

    private function animalRequest(): StoreUpdateAnimalRequest
    {
        $request = $this->createMock(StoreUpdateAnimalRequest::class);
        $request->expects($this->any())->method('validated')->willReturn([
            'name' => 'Rex',
            'species_id' => '1',
            'birth_date_is_estimated' => false,
            'size_id' => '1',
            'neutered' => false,
            'status_id' => '1',
        ]);

        return $request;
    }
}
