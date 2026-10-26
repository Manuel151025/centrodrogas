<?php

use App\Modules\Identidad\Enums\TipoDocumento;
use App\Modules\Identidad\Exceptions\DocumentoIncompleto;
use App\Modules\Identidad\Exceptions\MayoriaDeEdadNoDeclarada;
use App\Modules\Identidad\Models\User;
use App\Modules\Identidad\Seguridad\HuellaDocumento;
use App\Support\Tenancy\Drogueria;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * numero_documento cifrado en reposo y buscado por su huella (CLAUDE.md,
 * Seguridad), y la declaración de mayoría de edad del cliente.
 */

beforeEach(fn () => enDrogueria());

function conCedula(string $numero): User
{
    return User::factory()->create(['tipo_documento' => TipoDocumento::CedulaCiudadania, 'numero_documento' => $numero]);
}

function filaCruda(User $usuario): object
{
    return DB::table('users')->where('id', $usuario->id)->first();
}

it('el número se guarda cifrado: en la tabla no aparece, ni con puntos ni sin ellos', function () {
    $usuario = conCedula('1.117.500.123');
    $fila = filaCruda($usuario);

    expect($fila->numero_documento)->not->toContain('1117500123')
        ->and($fila->numero_documento)->not->toContain('1.117.500.123')
        ->and($usuario->fresh()->numero_documento)->toBe('1117500123');
});

it('se encuentra por documento sin descifrar, escrito como lo escriba la persona', function () {
    $usuario = conCedula('1117500123');
    conCedula('1117500999');

    expect(User::conDocumento(TipoDocumento::CedulaCiudadania, '1.117.500.123')->sole()->is($usuario))->toBeTrue()
        ->and(User::conDocumento(TipoDocumento::CedulaCiudadania, ' 1117-500-123 ')->sole()->is($usuario))->toBeTrue()
        ->and(User::conDocumento(TipoDocumento::CedulaExtranjeria, '1117500123')->exists())->toBeFalse();
});

it('la huella es un HMAC con clave propia, no un hash que se revierta probando números', function () {
    $huella = filaCruda(conCedula('1117500123'))->numero_documento_hash;

    expect($huella)->toHaveLength(64)
        ->and($huella)->not->toBe(hash('sha256', 'cedula_ciudadania:1117500123'))
        ->and($huella)->not->toBe(hash('sha256', '1117500123'))
        ->and($huella)->not->toBe((new HuellaDocumento(str_repeat('otra-clave-', 4)))->de(TipoDocumento::CedulaCiudadania, '1117500123'));
});

it('rotar APP_KEY no rompe ni el cifrado ni la búsqueda', function () {
    $usuario = conCedula('1117500123');

    // La clave vieja pasa a APP_PREVIOUS_KEYS y entra una nueva, como en una rotación real.
    config(['app.previous_keys' => [config('app.key')], 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    app()->forgetInstance('encrypter');
    User::encryptUsing(app('encrypter'));

    try {
        expect($usuario->fresh()->numero_documento)->toBe('1117500123')
            ->and(User::conDocumento(TipoDocumento::CedulaCiudadania, '1117500123')->sole()->is($usuario))->toBeTrue();
    } finally {
        User::encryptUsing(null);
    }
});

it('un mismo documento no abre dos cuentas; la misma cifra con otro tipo sí es otra persona', function () {
    conCedula('1117500123');

    expect(fn () => conCedula('1.117.500.123'))->toThrow(QueryException::class);

    User::factory()->create(['tipo_documento' => TipoDocumento::CedulaExtranjeria, 'numero_documento' => '1117500123']);
    expect(User::count())->toBe(2);
});

it('un número sin su tipo no se guarda', function () {
    expect(fn () => User::factory()->create(['tipo_documento' => null, 'numero_documento' => '1117500123']))
        ->toThrow(DocumentoIncompleto::class);
});

it('al quitar el documento se va también su huella', function () {
    $usuario = conCedula('1117500123');

    $usuario->update(['tipo_documento' => null, 'numero_documento' => null]);

    expect(filaCruda($usuario)->numero_documento_hash)->toBeNull();
});

it('cambiar el número recalcula la huella: el número viejo ya no encuentra a nadie', function () {
    $usuario = conCedula('1117500123');

    $usuario->update(['numero_documento' => '40000001']);

    expect(User::conDocumento(TipoDocumento::CedulaCiudadania, '1117500123')->exists())->toBeFalse()
        ->and(User::conDocumento(TipoDocumento::CedulaCiudadania, '40000001')->sole()->is($usuario))->toBeTrue();
});

it('el documento no sale al serializar el usuario', function () {
    $datos = conCedula('1117500123')->fresh()->toArray();

    expect($datos)->not->toHaveKeys(['numero_documento', 'numero_documento_hash'])
        ->and(json_encode($datos))->not->toContain('1117500123');
});

it('sin clave de huella no se guarda ningún documento: falla cerrado', function () {
    app()->forgetInstance(HuellaDocumento::class);
    config(['identidad.clave_huella_documento' => null]);

    expect(fn () => conCedula('1117500123'))->toThrow(RuntimeException::class);

    expect(User::withoutGlobalScopes()->count())->toBe(0);
});

it('un cliente no abre cuenta sin declarar que es mayor de edad', function () {
    expect(fn () => User::factory()->create(['mayoria_edad_declarada_at' => null]))
        ->toThrow(MayoriaDeEdadNoDeclarada::class);

    expect(User::withoutGlobalScopes()->count())->toBe(0);
});

it('al personal lo da de alta un administrador: no necesita la declaración', function () {
    $vendedor = User::factory()->deDrogueria(Drogueria::factory()->create())->create(['mayoria_edad_declarada_at' => null]);

    expect($vendedor->exists)->toBeTrue();
});

it('la declaración no llega por un formulario: no es asignable en masa', function () {
    $usuario = User::factory()->create(['mayoria_edad_declarada_at' => '2026-10-01 08:00:00']);

    $usuario->update(['mayoria_edad_declarada_at' => '2000-01-01 00:00:00']);

    expect($usuario->fresh()->mayoria_edad_declarada_at->format('Y-m-d'))->toBe('2026-10-01');
});
