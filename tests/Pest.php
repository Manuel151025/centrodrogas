<?php

use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Las pruebas de integración —las de tests/Feature y las de cada módulo en
| app/Modules/<Modulo>/Tests/Feature— corren sobre la aplicación completa y
| con la base de datos limpia. Las de arquitectura y las unitarias no
| necesitan Laravel.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', '../app/Modules/*/Tests/Feature');

// La concurrencia se prueba con procesos reales, que solo ven datos
// confirmados: aquí no hay transacción que revertir, se trunca.
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concurrencia');

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
*/

/**
 * Deja una droguería como droguería actual, como lo hará el middleware en
 * cada petición. Sin argumento, crea una.
 */
function enDrogueria(?Drogueria $drogueria = null): Drogueria
{
    $drogueria ??= Drogueria::factory()->create();

    app(DrogueriaActual::class)->establecer($drogueria->id);

    return $drogueria;
}
