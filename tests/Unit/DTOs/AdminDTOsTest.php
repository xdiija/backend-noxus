<?php

namespace Tests\Unit\DTOs;

use App\DTOs\Menu\MenuDTO;
use App\DTOs\Role\RoleDTO;
use App\DTOs\User\UpdateUserDTO;
use App\Enums\Status;
use App\Http\Requests\Menu\StoreUpdateMenuRequest;
use App\Http\Requests\Role\StoreUpdateRoleRequest;
use App\Http\Requests\User\StoreUpdateUserRequestRequest;
use PHPUnit\Framework\TestCase;

/**
 * DTOs da área administrativa (perfis, menus, usuários), com o FormRequest
 * substituído por mock.
 */
class AdminDTOsTest extends TestCase
{
    public function test_role_dto_maps_fields_and_keeps_permissions_out_of_the_model(): void
    {
        $permissions = [['menu_id' => 2, 'can_view' => 1, 'can_create' => 0, 'can_update' => 0]];

        $dto = RoleDTO::fromRequest($this->mockRequest(StoreUpdateRoleRequest::class, [
            'name' => 'Veterinário',
            'status' => '2',
            'permissions' => $permissions,
        ]));

        $this->assertSame(Status::INACTIVE->value, $dto->status);
        $this->assertSame($permissions, $dto->permissions);
        $this->assertSame(['name' => 'Veterinário', 'status' => 2], $dto->toArray());
    }

    public function test_role_dto_defaults_to_active_without_permissions(): void
    {
        $dto = RoleDTO::fromRequest($this->mockRequest(StoreUpdateRoleRequest::class, [
            'name' => 'Voluntário',
        ]));

        $this->assertSame(Status::ACTIVE->value, $dto->status);
        $this->assertSame([], $dto->permissions);
    }

    public function test_menu_dto_casts_values(): void
    {
        $dto = MenuDTO::fromRequest($this->mockRequest(StoreUpdateMenuRequest::class, [
            'name' => 'Animais',
            'route' => '/animals',
            'parent_id' => '10',
            'icon' => 'pets',
            'order' => '3',
            'status' => '1',
            'exclusive_noxus' => 0,
        ]));

        $this->assertSame([
            'name' => 'Animais',
            'route' => '/animals',
            'parent_id' => 10,
            'icon' => 'pets',
            'order' => 3,
            'status' => 1,
            'exclusive_noxus' => false,
        ], $dto->toArray());
    }

    public function test_menu_dto_container_menu_defaults(): void
    {
        $dto = MenuDTO::fromRequest($this->mockRequest(StoreUpdateMenuRequest::class, [
            'name' => 'Abrigo',
            'icon' => 'home',
            'exclusive_noxus' => true,
        ]));

        $this->assertNull($dto->route, 'menu agrupador não tem rota');
        $this->assertNull($dto->parent_id);
        $this->assertSame(0, $dto->order);
        $this->assertSame(Status::ACTIVE->value, $dto->status);
        $this->assertTrue($dto->exclusive_noxus);
    }

    public function test_update_user_dto_includes_password_only_when_informed(): void
    {
        $withPassword = UpdateUserDTO::fromRequest($this->mockRequest(StoreUpdateUserRequestRequest::class, [
            'name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'nova-senha',
            'status' => '1', 'role' => '2',
        ]))->toArray();

        $withoutPassword = UpdateUserDTO::fromRequest($this->mockRequest(StoreUpdateUserRequestRequest::class, [
            'name' => 'Ana', 'email' => 'ana@example.com', 'status' => '1', 'role' => '2',
        ]))->toArray();

        $this->assertSame('nova-senha', $withPassword['password']);
        $this->assertSame(2, $withPassword['role_id'], 'o campo "role" vira a coluna role_id');
        $this->assertArrayNotHasKey('password', $withoutPassword, 'senha em branco não sobrescreve a atual');
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function mockRequest(string $class, array $validated): object
    {
        $request = $this->createMock($class);
        // expects()->method(): o Request do Laravel já tem um método method()
        // (verbo HTTP), que esconde o $mock->method() do PHPUnit.
        $request->expects($this->any())->method('validated')->willReturn($validated);

        return $request;
    }
}
