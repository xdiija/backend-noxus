<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

trait CreatesApplication
{
    /**
     * Creates the application.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        // Com a config em cache (ex.: ambiente de carga ligado), o Laravel
        // ignora o <php><env> do phpunit.xml: os testes usariam o banco de
        // desenvolvimento e o RefreshDatabase o apagaria.
        if ($app->configurationIsCached()) {
            throw new \RuntimeException(
                'Configuração em cache detectada: os testes usariam o banco de desenvolvimento. '
                .'Rode `./scripts/loadtest-env.sh down` (ou `php artisan config:clear`) antes dos testes.'
            );
        }

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
