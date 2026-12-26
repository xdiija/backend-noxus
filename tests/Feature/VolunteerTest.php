<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\Volunteer;
use Database\Seeders\FosteringMenusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Module 5 — volunteers.
 *
 * Volunteers are org-scoped operational data (suppliers pattern): reads
 * filtered by organization, organization_id set server-side on create, and a
 * status toggle. The Admin role is granted full access so the permission gate
 * lets these requests through while exercising the route wiring.
 */
class VolunteerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('roles')->insert([
            ['id' => Role::NOXUS_ROLE, 'name' => 'Noxus', 'status' => 1],
            ['id' => Role::ADMIN_ROLE, 'name' => 'Admin', 'status' => 1],
        ]);

        $this->seed(FosteringMenusSeeder::class);
    }

    public function test_store_creates_volunteer_scoped_to_the_users_org(): void
    {
        [$org, $admin] = $this->orgWithAdmin();

        $this->actingAs($admin, 'api')
            ->postJson('/api/volunteers', [
                'name' => 'João Voluntário',
                'phone' => '(11) 99999-8888',
                'email' => 'joao@example.com',
                'role' => 'Motorista de resgate',
                'status' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'João Voluntário');

        $this->assertDatabaseHas('volunteers', [
            'name' => 'João Voluntário',
            'organization_id' => $org->id,
            'role' => 'Motorista de resgate',
        ]);
    }

    public function test_organization_id_from_request_body_is_ignored(): void
    {
        [$org, $admin] = $this->orgWithAdmin();
        [$orgB] = $this->orgWithAdmin();

        $this->actingAs($admin, 'api')
            ->postJson('/api/volunteers', [
                'name' => 'Maria',
                'status' => true,
                'organization_id' => $orgB->id,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('volunteers', [
            'name' => 'Maria',
            'organization_id' => $org->id,
        ]);
    }

    public function test_index_lists_only_own_orgs_volunteers(): void
    {
        [$org, $admin] = $this->orgWithAdmin();
        [$orgB] = $this->orgWithAdmin();

        $this->makeVolunteer($org, 'Minha Voluntária');
        $this->makeVolunteer($orgB, 'Voluntária Alheia');

        $this->actingAs($admin, 'api')
            ->getJson('/api/volunteers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Minha Voluntária');
    }

    public function test_update_edits_volunteer(): void
    {
        [$org, $admin] = $this->orgWithAdmin();
        $volunteer = $this->makeVolunteer($org, 'João');

        $this->actingAs($admin, 'api')
            ->putJson("/api/volunteers/{$volunteer->id}", [
                'name' => 'João Atualizado',
                'role' => 'Lar temporário',
                'status' => true,
            ])
            ->assertOk();

        $this->assertDatabaseHas('volunteers', [
            'id' => $volunteer->id,
            'name' => 'João Atualizado',
            'role' => 'Lar temporário',
        ]);
    }

    public function test_change_status_toggles_the_active_flag(): void
    {
        [$org, $admin] = $this->orgWithAdmin();
        $volunteer = $this->makeVolunteer($org, 'João');

        $this->actingAs($admin, 'api')
            ->putJson("/api/volunteers/{$volunteer->id}/status")
            ->assertOk();

        // nxb-92 (Q2): inativo agora é Status::INACTIVE (2), não 0.
        $this->assertDatabaseHas('volunteers', ['id' => $volunteer->id, 'status' => 2]);
    }

    #[TestDox('STS-01 a troca de status responde 200 com o VolunteerResource, igual ao show')]
    public function test_sts_01_change_status_returns_the_volunteer_resource(): void
    {
        [$org, $admin] = $this->orgWithAdmin();
        $volunteer = $this->makeVolunteer($org, 'João');

        $response = $this->actingAs($admin, 'api')
            ->putJson("/api/volunteers/{$volunteer->id}/status")
            ->assertOk()
            ->assertJsonPath('data.id', $volunteer->id)
            ->assertJsonPath('data.status', ['id' => 2, 'name' => 'Inativo']);

        $show = $this->actingAs($admin, 'api')->getJson("/api/volunteers/{$volunteer->id}");
        $this->assertSame($show->json(), $response->json());
    }

    #[TestDox('STS-04 o toggle do voluntário grava 2 quando estava 1 e 1 quando estava 2')]
    public function test_sts_04_volunteer_toggle_flips_between_active_and_inactive(): void
    {
        [$org, $admin] = $this->orgWithAdmin();
        $volunteer = $this->makeVolunteer($org, 'João');

        $this->actingAs($admin, 'api')->putJson("/api/volunteers/{$volunteer->id}/status")->assertOk();
        $this->assertSame(2, $volunteer->fresh()->status);

        $this->actingAs($admin, 'api')->putJson("/api/volunteers/{$volunteer->id}/status")->assertOk();
        $this->assertSame(1, $volunteer->fresh()->status);
    }

    #[TestDox('STS-04 o toggle do voluntário grava 1 quando o status não é 1')]
    public function test_sts_04_volunteer_toggle_activates_any_non_active_status(): void
    {
        [$org, $admin] = $this->orgWithAdmin();
        $volunteer = $this->makeVolunteer($org, 'João');
        DB::table('volunteers')->where('id', $volunteer->id)->update(['status' => 0]);

        $this->actingAs($admin, 'api')->putJson("/api/volunteers/{$volunteer->id}/status")->assertOk();
        $this->assertSame(1, $volunteer->fresh()->status);
    }

    #[TestDox('VOL-03 criar ou editar com status fora de 1 e 2 responde 422 com errors.status')]
    public function test_vol_03_status_other_than_active_or_inactive_is_rejected(): void
    {
        [$org, $admin] = $this->orgWithAdmin();
        $volunteer = $this->makeVolunteer($org, 'João');

        foreach ([0, 3, 'abc'] as $status) {
            $this->actingAs($admin, 'api')
                ->postJson('/api/volunteers', ['name' => 'Ana', 'status' => $status])
                ->assertStatus(422)
                ->assertJsonPath('errors.status', ['O status é inválido.']);

            $this->actingAs($admin, 'api')
                ->putJson("/api/volunteers/{$volunteer->id}", ['name' => 'João', 'status' => $status])
                ->assertStatus(422)
                ->assertJsonPath('errors.status', ['O status é inválido.']);
        }

        foreach ([1, 2] as $status) {
            $this->actingAs($admin, 'api')
                ->putJson("/api/volunteers/{$volunteer->id}", ['name' => 'João', 'status' => $status])
                ->assertOk()
                ->assertJsonPath('data.status.id', $status);
        }
    }

    #[TestDox('VOL-04 um voluntário inativo é lido com status {id: 2, name: Inativo}')]
    public function test_vol_04_inactive_volunteer_reads_as_inativo(): void
    {
        [$org, $admin] = $this->orgWithAdmin();
        $volunteer = $this->makeVolunteer($org, 'João');
        $volunteer->update(['status' => 2]);

        $this->actingAs($admin, 'api')
            ->getJson("/api/volunteers/{$volunteer->id}")
            ->assertOk()
            ->assertJsonPath('data.status', ['id' => 2, 'name' => 'Inativo']);

        $this->actingAs($admin, 'api')
            ->getJson('/api/volunteers')
            ->assertOk()
            ->assertJsonPath('data.0.status', ['id' => 2, 'name' => 'Inativo']);
    }

    public function test_destroy_soft_deletes_volunteer(): void
    {
        [$org, $admin] = $this->orgWithAdmin();
        $volunteer = $this->makeVolunteer($org, 'João');

        $this->actingAs($admin, 'api')
            ->deleteJson("/api/volunteers/{$volunteer->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('volunteers', ['id' => $volunteer->id]);
    }

    public function test_volunteer_from_another_org_is_not_reachable(): void
    {
        [, $adminA] = $this->orgWithAdmin();
        [$orgB] = $this->orgWithAdmin();

        $theirs = $this->makeVolunteer($orgB, 'Alheia');

        $this->actingAs($adminA, 'api')
            ->getJson("/api/volunteers/{$theirs->id}")
            ->assertNotFound();

        $this->actingAs($adminA, 'api')
            ->putJson("/api/volunteers/{$theirs->id}", ['name' => 'Hijack', 'status' => true])
            ->assertNotFound();

        $this->actingAs($adminA, 'api')
            ->deleteJson("/api/volunteers/{$theirs->id}")
            ->assertNotFound();
    }

    public function test_index_filter_searches_name_email_and_role(): void
    {
        [$org, $admin] = $this->orgWithAdmin();
        $this->makeVolunteer($org, 'Paula Vet');
        Volunteer::create(['organization_id' => $org->id, 'name' => 'Rui', 'role' => 'Veterinária', 'status' => 1]);
        Volunteer::create(['organization_id' => $org->id, 'name' => 'Lia', 'email' => 'lia@vetclinic.com', 'status' => 1]);
        $this->makeVolunteer($org, 'Outra');

        $this->actingAs($admin, 'api')
            ->getJson('/api/volunteers?filter=vet')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    // ---- helpers ---------------------------------------------------------

    /**
     * @return array{0: Organization, 1: User}
     */
    private function orgWithAdmin(): array
    {
        $org = Organization::create([
            'name' => 'Org '.Str::random(6),
            'tax_id' => (string) Str::uuid(),
        ]);

        $admin = User::create([
            'organization_id' => $org->id,
            'name' => 'User '.Str::random(6),
            'email' => Str::random(8).'@example.com',
            'password' => bcrypt('secret123'),
            'status' => 1,
            'role_id' => Role::ADMIN_ROLE,
        ]);

        return [$org, $admin];
    }

    private function makeVolunteer(Organization $org, string $name): Volunteer
    {
        return Volunteer::create([
            'organization_id' => $org->id,
            'name' => $name,
            'status' => 1,
        ]);
    }
}
