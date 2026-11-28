<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermissions;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Toda rota /api/* responde em JSON, mesmo quando o cliente não envia
 * `Accept: application/json` (curl, k6…). Por isso estes testes usam
 * get()/post() "crus" em vez de getJson()/postJson().
 */
class ApiJsonResponsesTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_json_401(): void
    {
        $this->get('/api/animals')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    public function test_missing_resource_returns_json_404(): void
    {
        $this->withoutMiddleware(CheckPermissions::class);

        $this->actingAs($this->makeAdmin(), 'api')
            ->get('/api/animals/999999')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    public function test_validation_error_returns_json_422(): void
    {
        $this->withoutMiddleware(CheckPermissions::class);

        $this->actingAs($this->makeAdmin(), 'api')
            ->post('/api/animals', [])
            ->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message', 'errors' => ['name']]);
    }

    private function makeAdmin(): User
    {
        DB::table('roles')->insert([
            ['id' => Role::NOXUS_ROLE, 'name' => 'Noxus', 'status' => 1],
            ['id' => Role::ADMIN_ROLE, 'name' => 'Admin', 'status' => 1],
        ]);

        $org = Organization::create(['name' => 'Org', 'tax_id' => '11222333000181']);

        return User::create([
            'organization_id' => $org->id,
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('secret123'),
            'status' => 1,
            'role_id' => Role::ADMIN_ROLE,
        ]);
    }
}
