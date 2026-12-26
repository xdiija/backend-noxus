<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\CheckPermissions;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\TestDox;
use RuntimeException;
use Tests\TestCase;

/**
 * nxb-92: o formato único de erro da API. Todo erro tem só `message` (PT-BR),
 * e o 422 tem também `errors`. As rotas /api/__test/* existem só aqui, para
 * disparar exceções que nenhuma rota real dispara de propósito.
 */
class ErrorResponsesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('api')->prefix('api/__test')->group(function () {
            Route::get('crash', fn () => throw new RuntimeException('segredo interno: senha=123'));
            Route::get('rule', fn () => throw new BusinessRuleException('Regra de teste violada.', 409));
            Route::get('teapot', fn () => abort(418));
            Route::get('own-message', fn () => abort(409, 'Texto escrito pelo código.'));
            Route::get('throttled', fn () => 'ok')->middleware('throttle:1,1');
        });
    }

    #[TestDox('ERR-01 validação falha responde 422 com message padrão e errors por campo')]
    public function test_err_01_validation_error_keeps_message_and_errors(): void
    {
        $this->withoutMiddleware(CheckPermissions::class);

        $response = $this->actingAs($this->makeAdmin(), 'api')
            ->postJson('/api/animals', [])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Erro na validação dos dados.');

        $this->assertSame(['message', 'errors'], array_keys($response->json()));
        $this->assertIsArray($response->json('errors.name'));
    }

    #[TestDox('ERR-06 requisição sem token responde 401 com Não autenticado.')]
    public function test_err_06_unauthenticated_request_gets_portuguese_message(): void
    {
        $this->get('/api/animals')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Não autenticado.']);
    }

    #[TestDox('ERR-07 registro ou rota inexistente responde 404 com Recurso não encontrado.')]
    public function test_err_07_missing_record_or_route_gets_generic_404(): void
    {
        $this->withoutMiddleware(CheckPermissions::class);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'api')->getJson('/api/animals/999999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Recurso não encontrado.']);

        $this->actingAs($admin, 'api')->getJson('/api/rota-que-nao-existe')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Recurso não encontrado.']);
    }

    #[TestDox('ERR-07 um 404 com mensagem própria do código mantém o texto')]
    public function test_err_07_own_404_message_is_kept(): void
    {
        $this->withoutMiddleware(CheckPermissions::class);

        $this->actingAs($this->makeAdmin(), 'api')->getJson('/api/users/999999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Usuário não encontrado ou inacessível.']);
    }

    #[TestDox('ERR-08 exceção não tratada com APP_DEBUG=false responde 500 só com a mensagem genérica')]
    public function test_err_08_unhandled_exception_hides_details_in_production(): void
    {
        config(['app.debug' => false]);

        $response = $this->getJson('/api/__test/crash')
            ->assertStatus(500)
            ->assertExactJson(['message' => 'Erro interno do servidor.']);

        $this->assertStringNotContainsString('segredo', $response->getContent());
    }

    #[TestDox('ERR-09 regra de negócio violada responde com o status da exceção e a mensagem da regra')]
    public function test_err_09_business_rule_keeps_status_and_message(): void
    {
        $this->getJson('/api/__test/rule')
            ->assertStatus(409)
            ->assertExactJson(['message' => 'Regra de teste violada.']);
    }

    #[TestDox('ERR-10 método não suportado responde 405 com Método não permitido.')]
    public function test_err_10_method_not_allowed_gets_portuguese_message(): void
    {
        $this->deleteJson('/api/auth/login')
            ->assertStatus(405)
            ->assertExactJson(['message' => 'Método não permitido.']);
    }

    #[TestDox('ERR-10 excesso de requisições responde 429 com a mensagem PT-BR e mantém o Retry-After')]
    public function test_err_10_throttled_request_gets_portuguese_message(): void
    {
        $this->getJson('/api/__test/throttled')->assertOk();

        $this->getJson('/api/__test/throttled')
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertExactJson(['message' => 'Muitas requisições. Tente novamente em instantes.']);
    }

    #[TestDox('ERR-10 outro erro HTTP sem mensagem própria responde Erro na requisição. e mantém o status')]
    public function test_err_10_other_http_error_gets_generic_message(): void
    {
        $this->getJson('/api/__test/teapot')
            ->assertStatus(418)
            ->assertExactJson(['message' => 'Erro na requisição.']);
    }

    #[TestDox('ERR-10 um erro HTTP com mensagem escrita pelo código mantém o texto')]
    public function test_err_10_own_http_message_is_kept(): void
    {
        $this->getJson('/api/__test/own-message')
            ->assertStatus(409)
            ->assertExactJson(['message' => 'Texto escrito pelo código.']);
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
