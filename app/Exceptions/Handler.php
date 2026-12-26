<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        // Regra de negócio violada é erro esperado do cliente (vira 4xx),
        // não falha do servidor: não vai para o log.
        BusinessRuleException::class,
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    /**
     * Toda rota da API responde em JSON (401, 403, 404, 422…), mesmo quando o
     * cliente não envia `Accept: application/json` (ex.: curl, k6).
     */
    protected function shouldReturnJson($request, Throwable $e): bool
    {
        return $request->is('api/*') || parent::shouldReturnJson($request, $e);
    }

    public function render($request, Throwable $exception)
    {
        if ($exception instanceof ValidationException) {
            return response()->json([
                'message' => 'Erro na validação dos dados.',
                'errors' => $exception->errors(),
            ], 422);
        }

        if ($exception instanceof BusinessRuleException) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->getStatusCode());
        }

        return parent::render($request, $exception);
    }

    /**
     * 401 sem token (ERR-06). Fora da API mantém o redirect do Laravel.
     */
    protected function unauthenticated($request, AuthenticationException $exception)
    {
        return $this->shouldReturnJson($request, $exception)
            ? response()->json(['message' => 'Não autenticado.'], 401)
            : parent::unauthenticated($request, $exception);
    }

    /**
     * Corpo JSON de todo erro que o Laravel renderiza sozinho (só roda quando
     * shouldReturnJson é verdadeiro). Erro HTTP: só `message`, em PT-BR quando
     * o texto é o padrão do framework (ERR-07, ERR-10). Qualquer outra
     * exceção: mensagem genérica sem detalhe (ERR-08), salvo em debug, onde o
     * Laravel mostra os detalhes para depurar.
     */
    protected function convertExceptionToArray(Throwable $e)
    {
        if (! $this->isHttpException($e)) {
            return config('app.debug')
                ? parent::convertExceptionToArray($e)
                : ['message' => 'Erro interno do servidor.'];
        }

        if (! $this->hasFrameworkMessage($e)) {
            return ['message' => $e->getMessage()];
        }

        return ['message' => match ($e->getStatusCode()) {
            404 => 'Recurso não encontrado.',
            405 => 'Método não permitido.',
            429 => 'Muitas requisições. Tente novamente em instantes.',
            default => 'Erro na requisição.',
        }];
    }

    /**
     * A mensagem veio do framework (vazia, rota/registro inexistente, método,
     * throttle, policy sem texto), não de um `abort(4xx, 'texto')` do código.
     */
    private function hasFrameworkMessage(HttpExceptionInterface $e): bool
    {
        $message = $e->getMessage();

        return $message === ''
            || $e instanceof MethodNotAllowedHttpException
            || $e instanceof ThrottleRequestsException
            || ($e instanceof NotFoundHttpException
                && ($e->getPrevious() instanceof ModelNotFoundException || str_starts_with($message, 'The route ')))
            || $message === 'This action is unauthorized.';
    }
}
