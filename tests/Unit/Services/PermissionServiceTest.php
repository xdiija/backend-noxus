<?php

namespace Tests\Unit\Services;

use App\Models\Menu;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regras de permissão isoladas do banco: o usuário autenticado é um model
 * não persistido, e Redis, Cache e a consulta de menus são mocks.
 */
class PermissionServiceTest extends TestCase
{
    #[DataProvider('roles')]
    public function test_role_helpers_classify_the_authenticated_user(int $roleId, bool $noxus, bool $admin, bool $regular): void
    {
        $this->be(new User(['role_id' => $roleId]), 'api');

        $this->assertSame($noxus, PermissionService::isNoxusUser());
        $this->assertSame($admin, PermissionService::isAdminUser());
        $this->assertSame($regular, PermissionService::isRegularUser());
    }

    public static function roles(): array
    {
        return [
            'Noxus' => [Role::NOXUS_ROLE, true, false, false],
            'Admin' => [Role::ADMIN_ROLE, false, true, false],
            'perfil comum' => [5, false, false, true],
        ];
    }

    public function test_prepare_permissions_fills_every_leaf_menu_and_denies_the_missing_ones(): void
    {
        $this->expectPermissionsCacheToBeCleared(['User:hasPermission:a', 'User:hasPermission:b']);

        // Menus-folha (com rota) existentes: 1, 2 e 3.
        $menu = Mockery::mock(Menu::class);
        $menu->shouldReceive('whereNotNull')->once()->with('route')->andReturnSelf();
        $menu->shouldReceive('pluck')->once()->with('id')->andReturn(collect([1, 2, 3]));

        $prepared = (new PermissionService)->preparePermissions([
            ['menu_id' => 1, 'can_view' => 1, 'can_create' => 1, 'can_update' => 0],
            ['menu_id' => 3, 'can_view' => 1, 'can_create' => 0, 'can_update' => 0],
        ], $menu, 'menu_id');

        $this->assertSame([
            1 => ['can_view' => 1, 'can_create' => 1, 'can_update' => 0],
            2 => ['can_view' => 0, 'can_create' => 0, 'can_update' => 0],
            3 => ['can_view' => 1, 'can_create' => 0, 'can_update' => 0],
        ], $prepared);
    }

    public function test_prepare_permissions_ignores_menus_that_are_not_leaf_menus(): void
    {
        $this->expectPermissionsCacheToBeCleared([]);

        // O menu 99 (agrupador, sem rota) não volta na consulta.
        $menu = Mockery::mock(Menu::class);
        $menu->shouldReceive('whereNotNull')->with('route')->andReturnSelf();
        $menu->shouldReceive('pluck')->with('id')->andReturn(collect([1]));

        $prepared = (new PermissionService)->preparePermissions([
            ['menu_id' => 99, 'can_view' => 1, 'can_create' => 1, 'can_update' => 1],
        ], $menu, 'menu_id');

        $this->assertSame([1 => ['can_view' => 0, 'can_create' => 0, 'can_update' => 0]], $prepared);
    }

    /** Alterar permissões invalida o cache de hasPermission de todos os usuários. */
    private function expectPermissionsCacheToBeCleared(array $keys): void
    {
        Redis::shouldReceive('smembers')->once()->with('user_permissions_keys')->andReturn($keys);
        Redis::shouldReceive('del')->once()->with('user_permissions_keys');

        foreach ($keys as $key) {
            Cache::shouldReceive('forget')->once()->with($key);
        }
    }
}
