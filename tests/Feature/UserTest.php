<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Concerns\AccessIds;
use Tests\Concerns\BuildsAccessFixtures;
use Tests\TestCase;

/**
 * Gestão de usuários pelo Admin da organização (permissão total em /users).
 * Isolamento entre organizações: TenantIsolationTest. Atribuição do perfil
 * Noxus: PermissionEscalationTest.
 */
class UserTest extends TestCase
{
    use BuildsAccessFixtures, RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessFixtures();
        $this->org = $this->makeOrganization();
        $this->admin = $this->makeUser(Role::ADMIN_ROLE, $this->org);
    }

    public function test_store_creates_the_user_in_the_creator_organization(): void
    {
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/users', [
                'name' => 'Bruno',
                'email' => 'bruno@example.com',
                'password' => 'segredo1',
                'status' => 1,
                'role' => AccessIds::REGULAR_ROLE,
            ])
            ->assertCreated()
            ->assertJsonPath('data.organization.id', $this->org->id)
            ->assertJsonPath('data.role.id', AccessIds::REGULAR_ROLE);

        $this->assertTrue(Hash::check('segredo1', User::where('email', 'bruno@example.com')->value('password')));
    }

    public function test_store_validates_the_payload(): void
    {
        $this->actingAs($this->admin, 'api')
            ->postJson('/api/users', [
                'name' => 'Bo',
                'email' => $this->admin->email, // já existe
                'password' => '123',
                'status' => 7,
                'role' => 999,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'status', 'role']);
    }

    public function test_index_filters_by_name(): void
    {
        $this->makeUser(AccessIds::REGULAR_ROLE, $this->org, ['name' => 'Carla Souza']);
        $this->makeUser(AccessIds::REGULAR_ROLE, $this->org, ['name' => 'Diego Lima']);

        $this->actingAs($this->admin, 'api')
            ->getJson('/api/users?filter=Carla')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Carla Souza');
    }

    public function test_regular_user_does_not_see_admin_or_noxus_users(): void
    {
        $this->grant(AccessIds::REGULAR_ROLE, AccessIds::USERS_MENU, view: true);
        $regular = $this->makeUser(AccessIds::REGULAR_ROLE, $this->org);
        $this->makeUser(Role::NOXUS_ROLE, $this->org);

        $ids = collect($this->actingAs($regular, 'api')->getJson('/api/users')->assertOk()->json('data'))
            ->pluck('id')->all();

        $this->assertSame([$regular->id], $ids);
    }

    public function test_admin_cannot_open_a_noxus_user(): void
    {
        $noxus = $this->makeUser(Role::NOXUS_ROLE, $this->org);

        $this->actingAs($this->admin, 'api')
            ->getJson("/api/users/{$noxus->id}")
            ->assertNotFound()
            ->assertJson(['message' => 'Usuário não encontrado ou inacessível.']);
    }

    public function test_update_without_password_keeps_the_current_one(): void
    {
        $user = $this->makeUser(AccessIds::REGULAR_ROLE, $this->org);

        $this->actingAs($this->admin, 'api')
            ->putJson("/api/users/{$user->id}", $this->payloadFor($user, ['name' => 'Nome Novo']))
            ->assertOk()
            ->assertJsonPath('data.name', 'Nome Novo');

        $this->assertTrue(Hash::check('secret123', $user->fresh()->password));
    }

    public function test_update_with_password_hashes_the_new_one(): void
    {
        $user = $this->makeUser(AccessIds::REGULAR_ROLE, $this->org);

        $this->actingAs($this->admin, 'api')
            ->putJson("/api/users/{$user->id}", $this->payloadFor($user, ['password' => 'outra-senha']))
            ->assertOk();

        $this->assertTrue(Hash::check('outra-senha', $user->fresh()->password));
    }

    public function test_change_status_toggles_another_user(): void
    {
        $user = $this->makeUser(AccessIds::REGULAR_ROLE, $this->org);

        $this->actingAs($this->admin, 'api')
            ->putJson("/api/users/{$user->id}/status")
            ->assertOk()
            ->assertJsonPath('data.status', ['id' => 2, 'name' => 'Inativo']);

        $this->actingAs($this->admin, 'api')
            ->putJson("/api/users/{$user->id}/status")
            ->assertOk()
            ->assertJsonPath('data.status.id', 1);
    }

    #[TestDox('STS-03 a troca de status do usuário responde 200 com o UserResource, igual ao show')]
    public function test_sts_03_user_change_status_returns_the_user_resource(): void
    {
        $user = $this->makeUser(AccessIds::REGULAR_ROLE, $this->org);

        $response = $this->actingAs($this->admin, 'api')
            ->putJson("/api/users/{$user->id}/status")
            ->assertOk()
            ->assertJsonPath('data.status', ['id' => 2, 'name' => 'Inativo']);

        $show = $this->actingAs($this->admin, 'api')->getJson("/api/users/{$user->id}");
        $this->assertSame($show->json(), $response->json());
    }

    #[TestDox('STS-04 o toggle do usuário grava 2 quando estava 1 e 1 quando estava 2')]
    public function test_sts_04_user_toggle_flips_between_active_and_inactive(): void
    {
        $user = $this->makeUser(AccessIds::REGULAR_ROLE, $this->org);

        $this->actingAs($this->admin, 'api')->putJson("/api/users/{$user->id}/status")->assertOk();
        $this->assertSame(2, $user->fresh()->status);

        $this->actingAs($this->admin, 'api')->putJson("/api/users/{$user->id}/status")->assertOk();
        $this->assertSame(1, $user->fresh()->status);
    }

    public function test_user_cannot_change_their_own_status(): void
    {
        $this->actingAs($this->admin, 'api')
            ->putJson("/api/users/{$this->admin->id}/status")
            ->assertUnprocessable()
            ->assertJson(['message' => 'Não é possível alterar o status do próprio usuário.']);
    }

    public function test_user_changes_their_own_password(): void
    {
        $this->actingAs($this->admin, 'api')
            ->putJson("/api/users/{$this->admin->id}/change-password", [
                'old_password' => 'secret123',
                'new_password' => 'nova-senha',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('nova-senha', $this->admin->fresh()->password));
    }

    public function test_change_password_rejects_a_wrong_old_password(): void
    {
        $this->actingAs($this->admin, 'api')
            ->putJson("/api/users/{$this->admin->id}/change-password", [
                'old_password' => 'errada',
                'new_password' => 'nova-senha',
            ])
            ->assertUnprocessable()
            // nxb-92 (ERR-05): formato padrão do 422, mensagens em lista.
            ->assertJson(['errors' => ['old_password' => ['Senha antiga incorreta!']]]);

        $this->assertTrue(Hash::check('secret123', $this->admin->fresh()->password));
    }

    public function test_nobody_changes_another_users_password(): void
    {
        $other = $this->makeUser(AccessIds::REGULAR_ROLE, $this->org);

        $this->actingAs($this->admin, 'api')
            ->putJson("/api/users/{$other->id}/change-password", [
                'old_password' => 'secret123',
                'new_password' => 'nova-senha',
            ])
            ->assertUnprocessable()
            // nxb-92 (ERR-05): formato padrão do 422, mensagens em lista.
            ->assertJson(['errors' => ['id' => ['ID diferente do usuário logado!']]]);
    }

    #[TestDox('ERR-05 trocar a senha de outro id responde 422 com message e errors.id em lista')]
    public function test_err_05_password_change_for_another_id_uses_the_standard_422(): void
    {
        $other = $this->makeUser(AccessIds::REGULAR_ROLE, $this->org);

        $this->actingAs($this->admin, 'api')
            ->putJson("/api/users/{$other->id}/change-password", [
                'old_password' => 'secret123',
                'new_password' => 'nova-senha',
            ])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Erro na validação dos dados.',
                'errors' => ['id' => ['ID diferente do usuário logado!']],
            ]);
    }

    #[TestDox('ERR-02 usuário sem a permissão da rota recebe 403 com message e sem error')]
    public function test_err_02_forbidden_returns_message_only(): void
    {
        $regular = $this->makeUser(AccessIds::REGULAR_ROLE, $this->org);

        $this->actingAs($regular, 'api')
            ->getJson('/api/users')
            ->assertForbidden()
            ->assertExactJson(['message' => 'Usuário sem permissão para acessar este recurso!']);
    }

    public function test_change_password_requires_both_fields(): void
    {
        $this->actingAs($this->admin, 'api')
            ->putJson("/api/users/{$this->admin->id}/change-password", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['old_password', 'new_password']);
    }

    public function test_destroy_deletes_another_user(): void
    {
        $user = $this->makeUser(AccessIds::REGULAR_ROLE, $this->org);

        $this->actingAs($this->admin, 'api')
            ->deleteJson("/api/users/{$user->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_user_cannot_delete_themselves(): void
    {
        $this->actingAs($this->admin, 'api')
            ->deleteJson("/api/users/{$this->admin->id}")
            ->assertUnprocessable()
            ->assertJson(['message' => 'Não é possível excluir o próprio usuário.']);
    }

    public function test_noxus_sees_users_of_every_organization(): void
    {
        $noxus = $this->makeUser(Role::NOXUS_ROLE, $this->org);
        $elsewhere = $this->makeUser(AccessIds::REGULAR_ROLE, $this->makeOrganization('Outra ONG'));

        $ids = collect($this->actingAs($noxus, 'api')->getJson('/api/users?per_page=50')->assertOk()->json('data'))
            ->pluck('id');

        $this->assertContains($this->admin->id, $ids);
        $this->assertContains($elsewhere->id, $ids, 'Noxus não é limitado à própria organização');

        $this->actingAs($noxus, 'api')->getJson("/api/users/{$elsewhere->id}")->assertOk();
    }

    private function payloadFor(User $user, array $overrides = []): array
    {
        return $overrides + [
            'name' => $user->name,
            'email' => $user->email,
            'status' => 1,
            'role' => $user->role_id,
        ];
    }
}
