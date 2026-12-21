<?php

namespace Tests\Concerns;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AdminPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Perfis, menus e usuários usados pelos testes da área administrativa
 * (auth, perfis, menus, usuários).
 *
 * Ids explícitos: o RefreshDatabase desfaz cada teste com rollback, mas o
 * MySQL não reinicia o auto-increment, então ids "por ordem de inserção"
 * variariam entre os testes.
 */
trait BuildsAccessFixtures
{
    protected function seedAccessFixtures(): void
    {
        DB::table('roles')->insert([
            ['id' => Role::NOXUS_ROLE, 'name' => 'Noxus', 'status' => 1],
            ['id' => Role::ADMIN_ROLE, 'name' => 'Admin', 'status' => 1],
            ['id' => AccessIds::REGULAR_ROLE, 'name' => 'Voluntário', 'status' => 1],
        ]);

        DB::table('menus')->insert([
            ['id' => 1, 'name' => 'Administrativo', 'route' => null, 'icon' => 'admin_panel_settings', 'parent_id' => null, 'order' => 1, 'status' => 1, 'exclusive_noxus' => 0],
            ['id' => AccessIds::USERS_MENU, 'name' => 'Usuários', 'route' => '/users', 'icon' => 'manage_accounts', 'parent_id' => 1, 'order' => 1, 'status' => 1, 'exclusive_noxus' => 0],
            ['id' => AccessIds::ROLES_MENU, 'name' => 'Perfis', 'route' => '/roles', 'icon' => 'groups', 'parent_id' => 1, 'order' => 2, 'status' => 1, 'exclusive_noxus' => 1],
            ['id' => AccessIds::MENUS_MENU, 'name' => 'Menus', 'route' => '/menus', 'icon' => 'menu', 'parent_id' => 1, 'order' => 3, 'status' => 1, 'exclusive_noxus' => 1],
            ['id' => 5, 'name' => 'Abrigo', 'route' => null, 'icon' => 'pets', 'parent_id' => null, 'order' => 2, 'status' => 1, 'exclusive_noxus' => 0],
            ['id' => AccessIds::ANIMALS_MENU, 'name' => 'Animais', 'route' => '/animals', 'icon' => 'pets', 'parent_id' => 5, 'order' => 1, 'status' => 1, 'exclusive_noxus' => 0],
        ]);

        $this->seed(AdminPermissionsSeeder::class);

        // hasPermission() guarda o resultado em cache por usuário+rota+ação.
        User::forgetUserPermissionsCache();
    }

    protected function grant(int $roleId, int $menuId, bool $view = true, bool $create = false, bool $update = false): void
    {
        DB::table('role_menu')->updateOrInsert(
            ['role_id' => $roleId, 'menu_id' => $menuId],
            ['can_view' => $view, 'can_create' => $create, 'can_update' => $update],
        );

        User::forgetUserPermissionsCache();
    }

    protected function makeOrganization(string $name = 'ONG Teste'): Organization
    {
        return Organization::create(['name' => $name, 'tax_id' => (string) Str::uuid()]);
    }

    protected function makeUser(int $roleId, ?Organization $org = null, array $attributes = []): User
    {
        return User::create($attributes + [
            'organization_id' => ($org ?? $this->makeOrganization())->id,
            'name' => 'Usuário '.Str::random(5),
            'email' => Str::lower(Str::random(10)).'@example.com',
            'password' => bcrypt('secret123'),
            'status' => 1,
            'role_id' => $roleId,
        ]);
    }
}
