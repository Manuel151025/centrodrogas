<?php

use App\Support\Tenancy\DrogueriaActual;
use App\Support\Tenancy\SinDrogueriaActual;
use Illuminate\Support\Facades\Schema;

it('crea droguerias con las columnas exactas del doc 03 §6.2', function () {
    expect(Schema::getColumnListing('droguerias'))->toEqualCanonicalizing([
        'id', 'nombre', 'razon_social', 'nit', 'direccion', 'telefono', 'whatsapp', 'email',
        'ciudad', 'departamento', 'url_verificacion_ets', 'concepto_sanitario_numero',
        'concepto_sanitario_vence', 'logo', 'activa', 'created_at', 'updated_at',
    ]);
});

it('sin droguería establecida, preguntar cuál es lanza excepción', function () {
    expect(fn () => app(DrogueriaActual::class)->id())->toThrow(SinDrogueriaActual::class);
});

it('la droguería actual no se arrastra de una petición o un job al siguiente', function () {
    $drogueria = enDrogueria();
    expect(app(DrogueriaActual::class)->id())->toBe($drogueria->id);

    // Lo que hace Laravel al terminar cada petición y cada job.
    app()->forgetScopedInstances();

    expect(fn () => app(DrogueriaActual::class)->id())->toThrow(SinDrogueriaActual::class);
});
