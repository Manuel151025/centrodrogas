<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Las vistas usan @vite, y la integración continua no compila los assets: las pruebas no los piden. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * RefreshDatabase borra la base entera antes de migrar. Con la
     * configuración en caché o una variable de entorno equivocada, correr la
     * suite borraría la base de desarrollo, así que no se arranca contra
     * ninguna base que no sea de pruebas.
     *
     * Va aquí y no en beforeRefreshingDatabase(): RefreshDatabase define ese
     * método y, como Pest aplica el trait en la clase de cada prueba, lo
     * taparía.
     *
     * Pregunta a la conexión y no a la configuración: Laravel le aplica
     * DB_URL al conectarse sin reescribir la clave `database`, así que la
     * configuración puede decir una base y la conexión ir a otra. Armar la
     * conexión no la abre.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $base = (string) $app['db']->connection()->getDatabaseName();

        // `str_contains` y no `str_ends_with`: con --parallel las bases son *_testing_test_N.
        if (! str_contains($base, '_testing')) {
            throw new RuntimeException(
                "Las pruebas borran la base de datos y «{$base}» no es una base de pruebas (su nombre no contiene _testing). "
                .'Revisa phpunit.xml y corre php artisan config:clear.'
            );
        }

        return $app;
    }
}
