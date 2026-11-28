<?php

namespace Tests\Unit\Exceptions;

use App\Exceptions\BusinessRuleException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Converte exceções em respostas HTTP. Chama o Handler diretamente (sem rota,
 * sem banco): só a tradução exceção → status/JSON está sob teste.
 */
class HandlerTest extends TestCase
{
    private ExceptionHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handler = $this->app->make(ExceptionHandler::class);
    }

    public function test_validation_exception_becomes_422_with_field_errors(): void
    {
        $response = $this->handler->render(
            Request::create('/api/animals', 'POST'),
            ValidationException::withMessages(['name' => ['O nome é obrigatório.']])
        );

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame([
            'message' => 'Erro na validação dos dados.',
            'errors' => ['name' => ['O nome é obrigatório.']],
        ], json_decode($response->getContent(), true));
    }

    public function test_business_rule_exception_uses_its_own_status_code(): void
    {
        $response = $this->handler->render(
            Request::create('/api/kennels/1', 'DELETE'),
            new BusinessRuleException('Canil com animais alojados.', 409)
        );

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame(['message' => 'Canil com animais alojados.'], json_decode($response->getContent(), true));
    }

    public function test_business_rule_violations_are_not_logged(): void
    {
        $this->assertFalse($this->handler->shouldReport(new BusinessRuleException('Regra violada')));
        $this->assertTrue($this->handler->shouldReport(new \RuntimeException('Falha inesperada')));
    }

    public function test_api_routes_answer_json_even_without_accept_header(): void
    {
        $response = $this->handler->render(
            Request::create('/api/animals/999', 'GET'),
            new ModelNotFoundException
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString('application/json', $response->headers->get('Content-Type'));
    }

    public function test_non_api_routes_keep_the_default_html_rendering(): void
    {
        $response = $this->handler->render(
            Request::create('/pagina-inexistente', 'GET'),
            new ModelNotFoundException
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringNotContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }
}
