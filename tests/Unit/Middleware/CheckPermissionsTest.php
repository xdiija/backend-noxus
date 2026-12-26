<?php

namespace Tests\Unit\Middleware;

use App\Http\Middleware\CheckPermissions;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Mockery;
use Tests\TestCase;

/**
 * O middleware é chamado diretamente. O usuário é um mock que responde a
 * hasPermission() sem consultar banco/cache, e o "próximo" da cadeia é uma
 * closure que registra se foi executada.
 */
class CheckPermissionsTest extends TestCase
{
    private bool $nextCalled = false;

    public function test_lets_the_request_through_when_the_role_has_the_permission(): void
    {
        $this->actAs(5, hasPermission: true, menuKey: 'animals', permission: 'create');

        $response = $this->runMiddleware('animals', 'create');

        $this->assertTrue($this->nextCalled);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_blocks_with_403_when_the_role_lacks_the_permission(): void
    {
        $this->actAs(5, hasPermission: false, menuKey: 'animals', permission: 'update');

        $response = $this->runMiddleware('animals', 'update');

        $this->assertFalse($this->nextCalled, 'o controller não pode ser executado');
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(
            // nxb-92 (ERR-02): `error` virou `message`.
            ['message' => 'Usuário sem permissão para acessar este recurso!'],
            $response->getData(true)
        );
    }

    public function test_noxus_user_bypasses_the_permission_check(): void
    {
        // Mesmo sem a permissão no perfil, o Noxus passa.
        $this->actAs(Role::NOXUS_ROLE, hasPermission: false, menuKey: 'users', permission: 'view');

        $response = $this->runMiddleware('users', 'view');

        $this->assertTrue($this->nextCalled);
        $this->assertSame(200, $response->getStatusCode());
    }

    private function actAs(int $roleId, bool $hasPermission, string $menuKey, string $permission): void
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->role_id = $roleId;
        $user->shouldReceive('hasPermission')->once()->with($menuKey, $permission)->andReturn($hasPermission);

        $this->be($user, 'api');
    }

    private function runMiddleware(string $menuKey, string $permission)
    {
        return (new CheckPermissions)->handle(
            Request::create('/api/'.$menuKey),
            function () {
                $this->nextCalled = true;

                return new Response('ok', 200);
            },
            $menuKey,
            $permission
        );
    }
}
