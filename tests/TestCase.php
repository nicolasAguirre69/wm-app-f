<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Protección: las pruebas BORRAN y recrean la base (RefreshDatabase). Solo
     * pueden correr sobre la base de pruebas en memoria (SQLite, ver
     * phpunit.xml). Si la configuración está en caché ("php artisan optimize"
     * o "config:cache"), Laravel ignora phpunit.xml y usaría la base real
     * (wmc_prod): en ese caso se detiene ANTES de tocar nada.
     */
    protected function setUpTraits()
    {
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite') {
            throw new RuntimeException(
                'Las pruebas no están usando la base de pruebas (la configuración está en caché). '
                .'Corre "php artisan optimize:clear" y vuelve a intentarlo.'
            );
        }

        return parent::setUpTraits();
    }
}
