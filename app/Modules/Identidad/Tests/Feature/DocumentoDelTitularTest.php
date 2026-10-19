<?php

use App\Modules\Identidad\Enums\TipoDocumento;
use App\Modules\Identidad\Exceptions\DocumentoNoAdmitidoParaTitular;
use App\Modules\Identidad\Models\User;
use App\Support\Tenancy\Drogueria;

/*
 * El titular de una cuenta, cliente o personal, se identifica con documento
 * de adulto: CC, CE, pasaporte o PPT. La tarjeta de identidad es de menores:
 * podrá aparecer como documento del paciente en una fórmula, nunca como
 * titular.
 *
 * La lista va escrita aquí y no se lee de User::DOCUMENTOS_DE_TITULAR: si
 * alguien amplía la constante, esta prueba tiene que fallar.
 */

$admitidos = [
    TipoDocumento::CedulaCiudadania,
    TipoDocumento::CedulaExtranjeria,
    TipoDocumento::Pasaporte,
    TipoDocumento::PermisoProteccionTemporal,
];

// Todo lo demás que el enum conozca hoy o mañana: hoy, la tarjeta de identidad.
$noAdmitidos = array_filter(
    TipoDocumento::cases(),
    fn (TipoDocumento $tipo): bool => ! in_array($tipo, $admitidos, true),
);

/** Cada caso de la prueba lleva el nombre del documento. */
$porNombre = fn (array $tipos): array => array_combine(
    array_map(fn (TipoDocumento $tipo): string => $tipo->etiqueta(), $tipos),
    array_map(fn (TipoDocumento $tipo): array => [$tipo], $tipos),
);

$admitidos = $porNombre($admitidos);
$noAdmitidos = $porNombre($noAdmitidos);

it('un titular se registra con :dataset', function (TipoDocumento $tipo) {
    $usuario = User::factory()->create(['tipo_documento' => $tipo, 'numero_documento' => '1117500123']);

    expect($usuario->fresh()->tipo_documento)->toBe($tipo);
})->with($admitidos);

it('un titular no se registra con :dataset', function (TipoDocumento $tipo) {
    expect(fn () => User::factory()->create(['tipo_documento' => $tipo, 'numero_documento' => '1117500123']))
        ->toThrow(DocumentoNoAdmitidoParaTitular::class);

    expect(User::withoutGlobalScopes()->count())->toBe(0);
})->with($noAdmitidos);

it('tampoco el personal: el vendedor que se da de alta con :dataset queda sin crear', function (TipoDocumento $tipo) {
    $drogueria = Drogueria::factory()->create();

    expect(fn () => User::factory()->deDrogueria($drogueria)->create(['tipo_documento' => $tipo]))
        ->toThrow(DocumentoNoAdmitidoParaTitular::class);

    expect(User::withoutGlobalScopes()->count())->toBe(0);
})->with($noAdmitidos);

it('un titular no puede cambiar su documento por :dataset', function (TipoDocumento $tipo) {
    $usuario = User::factory()->create(['tipo_documento' => TipoDocumento::CedulaCiudadania]);

    expect(fn () => $usuario->update(['tipo_documento' => $tipo]))->toThrow(DocumentoNoAdmitidoParaTitular::class);

    expect($usuario->fresh()->tipo_documento)->toBe(TipoDocumento::CedulaCiudadania);
})->with($noAdmitidos);

it('el documento sigue siendo opcional al registrarse (RF01-01)', function () {
    $usuario = User::factory()->create(['tipo_documento' => null]);

    expect($usuario->fresh()->tipo_documento)->toBeNull();
});
