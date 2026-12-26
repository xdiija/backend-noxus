<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Concerns\AccessIds;
use Tests\Concerns\BuildsAccessFixtures;
use Tests\TestCase;

/**
 * CRUD de menus (exclusivo do Noxus) e a montagem da barra lateral por perfil
 * (GET /menus/getbyroles e /menus/getactive, sem exigência de permissão).
 */
class MenuTest extends TestCase
{
    use BuildsAccessFixtures, RefreshDatabase;

    private User $noxus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessFixtures();
        $this->noxus = $this->makeUser(Role::NOXUS_ROLE);
    }

    public function test_noxus_sidebar_has_the_full_active_tree(): void
    {
        Menu::find(AccessIds::ANIMALS_MENU)->update(['status' => 2]);

        $menus = $this->actingAs($this->noxus, 'api')
            ->getJson('/api/menus/getbyroles')
            ->assertOk()
            ->json('data');

        $this->assertSame(['Administrativo', 'Abrigo'], array_column($menus, 'name'));
        $this->assertSame(['Usuários', 'Perfis', 'Menus'], array_column($menus[0]['children'], 'name'));
        $this->assertSame([], $menus[1]['children'], 'filho inativo fica de fora');
    }

    public function test_regular_sidebar_only_shows_viewable_non_exclusive_menus(): void
    {
        $user = $this->makeUser(AccessIds::REGULAR_ROLE);
        $this->grant(AccessIds::REGULAR_ROLE, AccessIds::ANIMALS_MENU, view: true);
        // Concessão "indevida" num menu exclusivo do Noxus: continua oculto.
        $this->grant(AccessIds::REGULAR_ROLE, AccessIds::ROLES_MENU, view: true);

        $menus = $this->actingAs($user, 'api')
            ->getJson('/api/menus/getbyroles')
            ->assertOk()
            ->json('data');

        $this->assertSame(['Abrigo'], array_column($menus, 'name'));
        $this->assertSame(['Animais'], array_column($menus[0]['children'], 'name'));
    }

    public function test_sidebar_is_empty_when_the_role_is_inactive(): void
    {
        $user = $this->makeUser(AccessIds::REGULAR_ROLE);
        $this->grant(AccessIds::REGULAR_ROLE, AccessIds::ANIMALS_MENU, view: true);
        Role::find(AccessIds::REGULAR_ROLE)->update(['status' => 2]);

        $this->actingAs($user, 'api')
            ->getJson('/api/menus/getbyroles')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_active_menus_hide_noxus_exclusive_ones_from_other_users(): void
    {
        $forAdmin = $this->actingAs($this->makeUser(Role::ADMIN_ROLE), 'api')
            ->getJson('/api/menus/getactive')->assertOk()->json('data');

        $this->assertSame(['Administrativo', 'Abrigo'], array_column($forAdmin, 'name'));
        // Os filhos exclusivos continuam no agrupador; quem os bloqueia é o
        // hasPermission/CheckPermissions.
        $this->assertCount(3, $forAdmin[0]['children']);

        Menu::find(5)->update(['exclusive_noxus' => true]);

        $forAdmin = $this->actingAs($this->makeUser(Role::ADMIN_ROLE), 'api')
            ->getJson('/api/menus/getactive')->assertOk()->json('data');
        $forNoxus = $this->actingAs($this->noxus, 'api')
            ->getJson('/api/menus/getactive')->assertOk()->json('data');

        $this->assertSame(['Administrativo'], array_column($forAdmin, 'name'));
        $this->assertSame(['Administrativo', 'Abrigo'], array_column($forNoxus, 'name'));
    }

    public function test_index_lists_every_menu_with_its_parent(): void
    {
        $this->actingAs($this->noxus, 'api')
            ->getJson('/api/menus')
            ->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonPath('data.1.name', 'Usuários')
            ->assertJsonPath('data.1.parent.name', 'Administrativo')
            ->assertJsonPath('data.2.exclusive_noxus', true);
    }

    public function test_show_returns_the_menu(): void
    {
        $this->actingAs($this->noxus, 'api')
            ->getJson('/api/menus/'.AccessIds::USERS_MENU)
            ->assertOk()
            ->assertJsonPath('data.route', '/users')
            ->assertJsonPath('data.status', ['id' => 1, 'name' => 'Ativo']);
    }

    public function test_show_unknown_menu_returns_404(): void
    {
        $this->actingAs($this->noxus, 'api')->getJson('/api/menus/999')->assertNotFound();
    }

    public function test_store_creates_a_leaf_menu(): void
    {
        $this->actingAs($this->noxus, 'api')
            ->postJson('/api/menus', [
                'name' => 'Adoções',
                'route' => '/adoptions',
                'parent_id' => 5,
                'icon' => 'favorite',
                'order' => 2,
                'status' => 1,
                'exclusive_noxus' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Adoções');

        $this->assertDatabaseHas('menus', ['route' => '/adoptions', 'parent_id' => 5]);
    }

    public function test_store_validates_the_payload(): void
    {
        $this->actingAs($this->noxus, 'api')
            ->postJson('/api/menus', [
                'name' => 'Usuários', // já existe
                'route' => '/users',  // já existe
                'parent_id' => 999,
                'order' => 'primeiro',
                'status' => 5,
                'exclusive_noxus' => 'sim',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'route', 'icon', 'parent_id', 'order', 'status', 'exclusive_noxus']);
    }

    public function test_update_changes_the_menu_and_keeps_its_own_route(): void
    {
        $this->actingAs($this->noxus, 'api')
            ->putJson('/api/menus/'.AccessIds::USERS_MENU, [
                'id' => AccessIds::USERS_MENU,
                'name' => 'Usuários do sistema',
                'route' => '/users',
                'parent_id' => 1,
                'icon' => 'people',
                'order' => 5,
                'status' => 1,
                'exclusive_noxus' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Usuários do sistema')
            ->assertJsonPath('data.order', 5);
    }

    public function test_change_status_toggles_between_active_and_inactive(): void
    {
        $url = '/api/menus/'.AccessIds::ANIMALS_MENU.'/status';

        $this->actingAs($this->noxus, 'api')->putJson($url)->assertOk()->assertJsonPath('data.status.id', 2);
        $this->actingAs($this->noxus, 'api')->putJson($url)->assertOk()->assertJsonPath('data.status.id', 1);
    }

    #[TestDox('STS-03 a troca de status do menu responde 200 com o MenuResource, igual ao show')]
    public function test_sts_03_menu_change_status_returns_the_menu_resource(): void
    {
        $id = AccessIds::ANIMALS_MENU;

        $response = $this->actingAs($this->noxus, 'api')
            ->putJson("/api/menus/{$id}/status")
            ->assertOk()
            ->assertJsonPath('data.status', ['id' => 2, 'name' => 'Inativo']);

        $show = $this->actingAs($this->noxus, 'api')->getJson("/api/menus/{$id}");
        $this->assertSame($show->json(), $response->json());
    }

    public function test_destroy_removes_the_menu_and_its_permissions(): void
    {
        $this->grant(AccessIds::REGULAR_ROLE, AccessIds::ANIMALS_MENU);

        $this->actingAs($this->noxus, 'api')
            ->deleteJson('/api/menus/'.AccessIds::ANIMALS_MENU)
            ->assertNoContent();

        $this->assertSoftDeleted('menus', ['id' => AccessIds::ANIMALS_MENU]);
        $this->assertDatabaseMissing('role_menu', ['menu_id' => AccessIds::ANIMALS_MENU]);
    }

    public function test_admin_cannot_manage_menus(): void
    {
        $this->actingAs($this->makeUser(Role::ADMIN_ROLE), 'api')
            ->getJson('/api/menus')
            ->assertForbidden();
    }
}
