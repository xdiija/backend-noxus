<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Concerns\AccessIds;
use Tests\Concerns\BuildsAccessFixtures;
use Tests\TestCase;

/**
 * CRUD de perfis (roles) e suas permissões por menu (role_menu).
 *
 * Perfis são globais e exclusivos do Noxus (menu /roles é exclusive_noxus);
 * o bloqueio para Admin está em PermissionEscalationTest. A visibilidade
 * por perfil aparece em GET /roles/getactive, que não exige permissão.
 */
class RoleTest extends TestCase
{
    use BuildsAccessFixtures, RefreshDatabase;

    private User $noxus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessFixtures();
        $this->noxus = $this->makeUser(Role::NOXUS_ROLE);
    }

    public function test_noxus_lists_every_role(): void
    {
        $this->actingAs($this->noxus, 'api')
            ->getJson('/api/roles')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.status', ['id' => 1, 'name' => 'Ativo']);
    }

    public function test_active_roles_hide_inactive_ones_and_depend_on_who_asks(): void
    {
        Role::create(['name' => 'Desativado', 'status' => 2]);

        $names = fn (User $user) => collect(
            $this->actingAs($user, 'api')->getJson('/api/roles/getactive')->assertOk()->json('data')
        )->pluck('name')->all();

        $this->assertSame(['Noxus', 'Admin', 'Voluntário'], $names($this->noxus));
        $this->assertSame(['Admin', 'Voluntário'], $names($this->makeUser(Role::ADMIN_ROLE)));
        $this->assertSame(['Voluntário'], $names($this->makeUser(AccessIds::REGULAR_ROLE)));
    }

    public function test_store_creates_the_role_with_permissions_only_on_leaf_menus(): void
    {
        $response = $this->actingAs($this->noxus, 'api')
            ->postJson('/api/roles', [
                'name' => 'Veterinário',
                'status' => 1,
                'permissions' => [
                    ['menu_id' => AccessIds::ANIMALS_MENU, 'can_view' => true, 'can_create' => true, 'can_update' => false],
                    // Menu agrupador (sem rota): ignorado.
                    ['menu_id' => 5, 'can_view' => true, 'can_create' => true, 'can_update' => true],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Veterinário');

        $roleId = $response->json('data.id');

        $this->assertDatabaseHas('role_menu', [
            'role_id' => $roleId, 'menu_id' => AccessIds::ANIMALS_MENU,
            'can_view' => 1, 'can_create' => 1, 'can_update' => 0,
        ]);
        // Menu-folha não enviado é gravado como "sem permissão".
        $this->assertDatabaseHas('role_menu', [
            'role_id' => $roleId, 'menu_id' => AccessIds::USERS_MENU,
            'can_view' => 0, 'can_create' => 0, 'can_update' => 0,
        ]);
        $this->assertDatabaseMissing('role_menu', ['role_id' => $roleId, 'menu_id' => 5]);
    }

    public function test_store_requires_at_least_one_enabled_permission(): void
    {
        $this->actingAs($this->noxus, 'api')
            ->postJson('/api/roles', [
                'name' => 'Sem acesso',
                'status' => 1,
                'permissions' => [
                    ['menu_id' => AccessIds::ANIMALS_MENU, 'can_view' => false, 'can_create' => false, 'can_update' => false],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.permissions.0', 'O perfil deve ter pelo menos uma permissão habilitada.');
    }

    public function test_store_validates_the_payload(): void
    {
        $this->actingAs($this->noxus, 'api')
            ->postJson('/api/roles', [
                'name' => 'Admin', // já existe
                'status' => 9,
                'permissions' => [['menu_id' => 999, 'can_view' => 'talvez']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'name', 'status',
                'permissions.0.menu_id', 'permissions.0.can_view',
                'permissions.0.can_create', 'permissions.0.can_update',
            ]);
    }

    public function test_show_can_include_the_permissions(): void
    {
        $this->grant(AccessIds::REGULAR_ROLE, AccessIds::ANIMALS_MENU, view: true, create: true);

        $this->actingAs($this->noxus, 'api')
            ->getJson('/api/roles/'.AccessIds::REGULAR_ROLE.'?show_permissions=1')
            ->assertOk()
            ->assertJsonPath('data.name', 'Voluntário')
            ->assertJsonPath('data.permissions', [[
                'menu_id' => AccessIds::ANIMALS_MENU, 'can_view' => 1, 'can_create' => 1, 'can_update' => 0,
            ]]);
    }

    public function test_show_unknown_role_returns_404(): void
    {
        $this->actingAs($this->noxus, 'api')
            ->getJson('/api/roles/999')
            ->assertNotFound()
            ->assertJson(['message' => 'Perfil não encontrado ou inacessível.']);
    }

    public function test_update_renames_and_replaces_the_permissions(): void
    {
        $this->grant(AccessIds::REGULAR_ROLE, AccessIds::ANIMALS_MENU, view: true);

        $this->actingAs($this->noxus, 'api')
            ->putJson('/api/roles/'.AccessIds::REGULAR_ROLE, [
                'name' => 'Voluntário sênior',
                'status' => 1,
                'permissions' => [
                    ['menu_id' => AccessIds::USERS_MENU, 'can_view' => true, 'can_create' => false, 'can_update' => false],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Voluntário sênior');

        $this->assertDatabaseHas('role_menu', [
            'role_id' => AccessIds::REGULAR_ROLE, 'menu_id' => AccessIds::USERS_MENU, 'can_view' => 1,
        ]);
        $this->assertDatabaseHas('role_menu', [
            'role_id' => AccessIds::REGULAR_ROLE, 'menu_id' => AccessIds::ANIMALS_MENU, 'can_view' => 0,
        ]);
    }

    public function test_change_status_toggles_a_role_without_users(): void
    {
        $role = Role::create(['name' => 'Temporário', 'status' => 1]);

        $this->actingAs($this->noxus, 'api')
            ->putJson("/api/roles/{$role->id}/status")
            ->assertOk()
            ->assertJsonPath('data.status.id', 2);

        $this->actingAs($this->noxus, 'api')
            ->putJson("/api/roles/{$role->id}/status")
            ->assertOk()
            ->assertJsonPath('data.status.id', 1);
    }

    #[TestDox('STS-03 a troca de status do perfil responde 200 com o RoleResource, igual ao show')]
    public function test_sts_03_role_change_status_returns_the_role_resource(): void
    {
        $role = Role::create(['name' => 'Temporário', 'status' => 1]);

        $response = $this->actingAs($this->noxus, 'api')
            ->putJson("/api/roles/{$role->id}/status")
            ->assertOk()
            ->assertJsonPath('data.status', ['id' => 2, 'name' => 'Inativo']);

        $show = $this->actingAs($this->noxus, 'api')->getJson("/api/roles/{$role->id}");
        $this->assertSame($show->json(), $response->json());
    }

    public function test_role_with_users_cannot_be_deactivated(): void
    {
        $this->makeUser(AccessIds::REGULAR_ROLE);

        $this->actingAs($this->noxus, 'api')
            ->putJson('/api/roles/'.AccessIds::REGULAR_ROLE.'/status')
            ->assertUnprocessable()
            ->assertJson(['message' => 'Não é possível inativar um perfil com usuários vinculados.']);
    }

    public function test_destroy_removes_the_role_and_its_permissions(): void
    {
        $role = Role::create(['name' => 'Temporário', 'status' => 1]);
        $this->grant($role->id, AccessIds::ANIMALS_MENU);

        $this->actingAs($this->noxus, 'api')
            ->deleteJson("/api/roles/{$role->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('roles', ['id' => $role->id]);
        $this->assertDatabaseMissing('role_menu', ['role_id' => $role->id]);
    }

    public function test_role_with_users_cannot_be_deleted(): void
    {
        $this->makeUser(AccessIds::REGULAR_ROLE);

        $this->actingAs($this->noxus, 'api')
            ->deleteJson('/api/roles/'.AccessIds::REGULAR_ROLE)
            ->assertUnprocessable()
            ->assertJson(['message' => 'Não é possível excluir um perfil com usuários vinculados.']);
    }

    /**
     * A rota /roles é exclusiva do Noxus, mas o RoleService também filtra os
     * perfis privilegiados para os demais (defesa em profundidade). Chamado
     * direto, sem a rota, para exercitar esses ramos.
     */
    public function test_find_hides_privileged_roles_from_lower_roles(): void
    {
        $service = app(RoleService::class);
        $visible = function (User $user, int $roleId) use ($service): bool {
            $this->actingAs($user, 'api');
            try {
                $service->find((string) $roleId);

                return true;
            } catch (ModelNotFoundException) {
                return false;
            }
        };

        $admin = $this->makeUser(Role::ADMIN_ROLE);
        $regular = $this->makeUser(AccessIds::REGULAR_ROLE);

        $this->assertTrue($visible($this->noxus, Role::NOXUS_ROLE));
        $this->assertFalse($visible($admin, Role::NOXUS_ROLE));
        $this->assertTrue($visible($admin, Role::ADMIN_ROLE));
        $this->assertFalse($visible($regular, Role::ADMIN_ROLE));
        $this->assertTrue($visible($regular, AccessIds::REGULAR_ROLE));
    }
}
