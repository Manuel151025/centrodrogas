<?php

use App\Support\Database\Seeders\DrogueriaInicialSeeder;
use App\Support\Tenancy\Drogueria;
use Illuminate\Database\QueryException;

/*
 * La droguería con la que arranca el sistema sale del entorno, nunca de datos
 * inventados en el código (config/drogueria.php), y solo se crea una vez.
 */

beforeEach(function () {
    config(['drogueria.inicial' => [
        'nombre' => 'Centrodrogas', 'razon_social' => 'Droguería de prueba S.A.S.', 'nit' => '900000000-1',
        'direccion' => null, 'telefono' => null, 'whatsapp' => null, 'email' => null,
        'ciudad' => 'Florencia', 'departamento' => 'Caquetá', 'url_verificacion_ets' => null,
    ]]);
});

it('crea la droguería con los datos del entorno', function () {
    (new DrogueriaInicialSeeder)->run();

    expect(Drogueria::sole()->only(['nombre', 'nit', 'ciudad', 'activa']))
        ->toBe(['nombre' => 'Centrodrogas', 'nit' => '900000000-1', 'ciudad' => 'Florencia', 'activa' => true]);
});

it('se niega a correr sin nombre, razón social o NIT, y no crea nada', function (string $campo) {
    config(["drogueria.inicial.{$campo}" => '']);

    expect(fn () => (new DrogueriaInicialSeeder)->run())->toThrow(RuntimeException::class, 'DROGUERIA_'.strtoupper($campo));

    expect(Drogueria::count())->toBe(0);
})->with(['nombre', 'razon_social', 'nit']);

it('correrlo otra vez no duplica la droguería ni pisa lo que se cambió después', function () {
    (new DrogueriaInicialSeeder)->run();
    Drogueria::sole()->update(['telefono' => '3001234567']);

    (new DrogueriaInicialSeeder)->run();

    expect(Drogueria::count())->toBe(1)
        ->and(Drogueria::sole()->telefono)->toBe('3001234567');
});

it('si ya hay una droguería, no crea otra aunque el NIT del entorno ya no coincida', function () {
    Drogueria::factory()->create(['nit' => '900000000-7']);

    (new DrogueriaInicialSeeder)->run();

    expect(Drogueria::count())->toBe(1)
        ->and(Drogueria::sole()->nit)->toBe('900000000-7');
});

it('dos droguerías no pueden tener el mismo NIT', function () {
    Drogueria::factory()->create(['nit' => '900000000-1']);

    expect(fn () => Drogueria::factory()->create(['nit' => '900000000-1']))->toThrow(QueryException::class);
});
