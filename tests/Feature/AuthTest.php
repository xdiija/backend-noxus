<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Concerns\BuildsAccessFixtures;
use Tests\TestCase;

/**
 * Fluxo real de autenticação JWT: login → me → refresh → logout.
 *
 * O token é entregue no cookie HttpOnly `token` (não no corpo). Entre uma
 * requisição e outra os guards são descartados: no teste a aplicação é a
 * mesma, e o JWTGuard guardaria o usuário da requisição anterior.
 */
class AuthTest extends TestCase
{
    use BuildsAccessFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessFixtures();
    }

    public function test_login_returns_the_token_cookie_menus_and_permissions(): void
    {
        $org = $this->makeOrganization('ONG Patinhas');
        $this->makeUser(Role::ADMIN_ROLE, $org, ['name' => 'Ana', 'email' => 'ana@example.com']);

        $response = $this->login('ana@example.com', 'secret123')
            ->assertOk()
            ->assertJsonPath('user.name', 'Ana')
            ->assertJsonPath('user.organization.name', 'ONG Patinhas')
            ->assertJsonPath('permissions.users', ['view' => true, 'create' => true, 'update' => true])
            ->assertJsonMissingPath('permissions.roles')
            ->assertJsonStructure(['user', 'menus', 'permissions', 'expires_in']);

        $this->assertNotEmpty($this->tokenFrom($response));

        // O Admin só enxerga o menu "Administrativo > Usuários": Perfis e
        // Menus são exclusivos do Noxus e "Abrigo" não tem filho liberado.
        $menus = $response->json('menus');
        $this->assertCount(1, $menus);
        $this->assertSame('Administrativo', $menus[0]['name']);
        $this->assertSame(['Usuários'], array_column($menus[0]['children'], 'name'));
    }

    public function test_login_with_wrong_password_is_rejected(): void
    {
        $this->makeUser(Role::ADMIN_ROLE, attributes: ['email' => 'ana@example.com']);

        $this->login('ana@example.com', 'senha-errada')
            ->assertUnauthorized()
            // nxb-92 (ERR-03): `error` virou `message`.
            ->assertExactJson(['message' => 'Email ou senha incorretos.'])
            ->assertCookieMissing('token');
    }

    #[TestDox('ERR-03 login com senha errada ou email desconhecido responde 401 com message e sem error')]
    public function test_err_03_wrong_credentials_return_message_only(): void
    {
        $this->makeUser(Role::ADMIN_ROLE, attributes: ['email' => 'ana@example.com']);

        foreach ([['ana@example.com', 'senha-errada'], ['ninguem@example.com', 'secret123']] as [$email, $password]) {
            $this->login($email, $password)
                ->assertUnauthorized()
                ->assertExactJson(['message' => 'Email ou senha incorretos.']);
        }
    }

    #[TestDox('ERR-04 login de usuário inativo responde 401 com message, code inactive_user e sem error')]
    public function test_err_04_inactive_user_gets_message_and_code(): void
    {
        $this->makeUser(Role::ADMIN_ROLE, attributes: ['email' => 'ana@example.com', 'status' => 2]);

        $this->login('ana@example.com', 'secret123')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Usuário inativo.', 'code' => 'inactive_user'])
            ->assertCookieMissing('token');
    }

    public function test_login_with_unknown_email_is_rejected(): void
    {
        $this->login('ninguem@example.com', 'secret123')->assertUnauthorized();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $this->makeUser(Role::ADMIN_ROLE, attributes: ['email' => 'ana@example.com', 'status' => 2]);

        $this->login('ana@example.com', 'secret123')
            ->assertUnauthorized()
            // nxb-92 (ERR-04): `error` virou `code`.
            ->assertExactJson(['message' => 'Usuário inativo.', 'code' => 'inactive_user']);
    }

    public function test_me_returns_the_authenticated_user_with_a_bearer_token(): void
    {
        $org = $this->makeOrganization('ONG Patinhas');
        $user = $this->makeUser(Role::ADMIN_ROLE, $org, ['email' => 'ana@example.com']);
        $token = $this->tokenFrom($this->login('ana@example.com', 'secret123'));

        $this->withToken($token)->postJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', 'ana@example.com')
            ->assertJsonPath('role.id', Role::ADMIN_ROLE)
            ->assertJsonPath('organization.name', 'ONG Patinhas')
            ->assertJsonPath('permissions.users.view', true);
    }

    public function test_me_accepts_the_token_from_the_cookie(): void
    {
        $this->makeUser(Role::ADMIN_ROLE, attributes: ['email' => 'ana@example.com']);
        $token = $this->tokenFrom($this->login('ana@example.com', 'secret123'));

        // É assim que o frontend autentica: o middleware Authenticate copia o
        // cookie para o cabeçalho Authorization. Guards descartados para não
        // reaproveitar o usuário do login; withCredentials() porque requisições
        // JSON do teste só enviam cookies com ele.
        $this->forgetGuards();
        $this->withCredentials()
            ->withUnencryptedCookie('token', $token)
            ->postJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('email', 'ana@example.com');
    }

    public function test_cookie_with_an_invalid_token_is_rejected(): void
    {
        $this->withCredentials()
            ->withUnencryptedCookie('token', 'token-invalido')
            ->postJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_noxus_gets_every_permission(): void
    {
        $this->makeUser(Role::NOXUS_ROLE, attributes: ['email' => 'root@example.com']);
        $token = $this->tokenFrom($this->login('root@example.com', 'secret123'));

        $permissions = $this->withToken($token)->postJson('/api/auth/me')->assertOk()->json('permissions');

        $all = ['view' => true, 'create' => true, 'update' => true];
        $this->assertSame(
            ['users' => $all, 'roles' => $all, 'menus' => $all, 'animals' => $all],
            $permissions
        );
    }

    public function test_me_without_token_is_unauthorized(): void
    {
        $this->postJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_refresh_issues_a_new_token_and_revokes_the_old_one(): void
    {
        $this->makeUser(Role::ADMIN_ROLE, attributes: ['email' => 'ana@example.com']);
        $old = $this->tokenFrom($this->login('ana@example.com', 'secret123'));

        $this->forgetGuards();
        $refresh = $this->withToken($old)->postJson('/api/auth/refresh')
            ->assertOk()
            ->assertJsonStructure(['expires_in']);
        $new = $this->tokenFrom($refresh);

        $this->assertNotSame($old, $new);

        $this->forgetGuards();
        $this->withToken($old)->postJson('/api/auth/me')->assertUnauthorized();

        $this->forgetGuards();
        $this->withToken($new)->postJson('/api/auth/me')->assertOk();
    }

    public function test_logout_invalidates_the_token_and_clears_the_cookie(): void
    {
        $this->makeUser(Role::ADMIN_ROLE, attributes: ['email' => 'ana@example.com']);
        $token = $this->tokenFrom($this->login('ana@example.com', 'secret123'));

        $this->forgetGuards();
        $logout = $this->withToken($token)->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJson(['message' => 'Successfully logged out']);

        $this->assertTrue($logout->getCookie('token', false)->isCleared());

        $this->forgetGuards();
        $this->withToken($token)->postJson('/api/auth/me')->assertUnauthorized();
    }

    private function login(string $email, string $password): TestResponse
    {
        return $this->postJson('/api/auth/login', ['email' => $email, 'password' => $password]);
    }

    private function tokenFrom(TestResponse $response): string
    {
        return $response->getCookie('token', false)->getValue();
    }

    /**
     * Simula uma requisição "nova": num servidor real cada requisição começa
     * do zero, mas no teste a aplicação é reaproveitada — o guard e o
     * singleton do JWT guardariam o usuário/token da requisição anterior.
     */
    private function forgetGuards(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        $this->app->forgetInstance('tymon.jwt.auth');
        $this->flushHeaders();
    }
}
