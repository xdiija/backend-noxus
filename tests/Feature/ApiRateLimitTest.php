<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * O limite de requisições da API vem de config('app.api_rate_limit')
 * (env API_RATE_LIMIT). 0 desliga o limite no ambiente de testes de carga.
 *
 * Usa uma rota pública (/api/auth/login) para não depender de usuário: sem
 * login, o limite é contado por IP.
 */
class ApiRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_requests_beyond_the_limit_get_429(): void
    {
        config(['app.api_rate_limit' => 2]);

        $this->login()->assertUnauthorized()->assertHeader('X-RateLimit-Limit', 2);
        $this->login()->assertUnauthorized()->assertHeader('X-RateLimit-Remaining', 0);

        $this->login()->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_zero_disables_the_limit(): void
    {
        config(['app.api_rate_limit' => 0]);

        for ($i = 0; $i < 5; $i++) {
            $this->login()->assertUnauthorized()->assertHeaderMissing('X-RateLimit-Limit');
        }
    }

    private function login()
    {
        return $this->postJson('/api/auth/login', ['email' => 'x@example.com', 'password' => 'errada']);
    }
}
