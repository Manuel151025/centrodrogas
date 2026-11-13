<?php

use App\Modules\Identidad\Models\User;
use App\Modules\Shared\Enums\TipoMovimiento;
use App\Support\Auditoria\AuditoriaInmutable;
use App\Support\Auditoria\Bitacora;
use App\Support\Auditoria\DatoProhibidoEnAuditoria;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\DrogueriaActual;
use App\Support\Tenancy\SinDrogueriaActual;
use App\Support\Trazabilidad\AsignarCorrelationId;
use App\Support\Trazabilidad\CorrelationId;
use Illuminate\Database\QueryException;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * La bitácora inmutable `auditoria` (HU-00, RF02-05).
 */

beforeEach(function () {
    $this->drogueria = enDrogueria();
    $this->usuario = User::factory()->deDrogueria($this->drogueria)->create();
    $this->bitacora = app(Bitacora::class);
});

it('registra quién, qué, sobre qué, antes y después, con el correlation_id en curso', function () {
    $registro = $this->bitacora->registrar(
        'producto.precio_cambiado', $this->usuario->id, 'producto', 42,
        ['precio' => '9800.00'], ['precio' => '10400.00', 'tipo' => TipoMovimiento::AjustePositivo, 'el' => new DateTimeImmutable('2026-11-13 10:00', new DateTimeZone('America/Bogota'))],
    );

    $guardado = RegistroAuditoria::sole();

    expect($guardado->id)->toBe($registro->id)
        ->and($guardado->drogueria_id)->toBe($this->drogueria->id)
        ->and($guardado->user_id)->toBe($this->usuario->id)
        ->and($guardado->accion)->toBe('producto.precio_cambiado')
        ->and($guardado->modelo)->toBe('producto')
        ->and($guardado->modelo_id)->toBe('42')
        ->and($guardado->antes_json)->toBe(['precio' => '9800.00'])
        // toEqual y no toBe: el tipo JSON de MySQL no conserva el orden de las claves.
        ->and($guardado->despues_json)->toEqual(['precio' => '10400.00', 'tipo' => TipoMovimiento::AjustePositivo->value, 'el' => '2026-11-13T10:00:00-05:00'])
        ->and($guardado->correlation_id)->toBe(CorrelationId::actual())
        ->and($guardado->created_at)->not->toBeNull();
});

it('en una petición guarda la IP y el navegador, y el mismo correlation_id que devuelve la respuesta', function () {
    Route::get('/_prueba/auditoria', function () {
        app(DrogueriaActual::class)->establecer(Drogueria::query()->value('id'));

        return response()->json(['id' => app(Bitacora::class)->registrar('lote.bloqueado', null, 'lote', 7)->id]);
    });

    $respuesta = $this->withHeaders(['User-Agent' => 'Lector de prueba'])->getJson('/_prueba/auditoria');

    $registro = RegistroAuditoria::sole();

    expect($registro->ip)->toBe('127.0.0.1')
        ->and($registro->user_agent)->toBe('Lector de prueba')
        ->and($registro->user_id)->toBeNull()
        ->and($registro->correlation_id)->toBe($respuesta->headers->get(AsignarCorrelationId::CABECERA));
});

it('detrás de un proxy de confianza guarda la IP del cliente, no la del proxy', function () {
    TrustProxies::at('*');

    Route::get('/_prueba/proxy', function () {
        app(DrogueriaActual::class)->establecer(Drogueria::query()->value('id'));
        app(Bitacora::class)->registrar('lote.bloqueado', null, 'lote', 7);

        return 'ok';
    });

    try {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.5'])
            ->get('/_prueba/proxy')->assertOk();
    } finally {
        TrustProxies::flushState();
    }

    expect(RegistroAuditoria::sole()->ip)->toBe('203.0.113.5');
});

it('un navegador con bytes que no son UTF-8 no tumba la acción auditada', function () {
    Route::get('/_prueba/navegador', function () {
        app(DrogueriaActual::class)->establecer(Drogueria::query()->value('id'));
        app(Bitacora::class)->registrar('lote.bloqueado', null, 'lote', 7);

        return 'ok';
    });

    $this->withHeaders(['User-Agent' => "Mozilla \xff\xfe raro"])->get('/_prueba/navegador')->assertOk();

    expect(RegistroAuditoria::sole()->user_agent)->toStartWith('Mozilla ')->toEndWith(' raro')
        ->and(mb_check_encoding(RegistroAuditoria::sole()->user_agent, 'UTF-8'))->toBeTrue();
});

it('la IP y el navegador no viajan dentro de los jobs, y la petición los conserva', function () {
    config(['queue.default' => 'database']);

    Route::get('/_prueba/job', function () {
        app(DrogueriaActual::class)->establecer(Drogueria::query()->value('id'));
        dispatch(fn () => null);
        app(Bitacora::class)->registrar('lote.bloqueado', null, 'lote', 7);

        return 'ok';
    });

    $id = $this->withHeaders(['User-Agent' => 'Navegador-que-no-debe-viajar'])->get('/_prueba/job')->headers->get(AsignarCorrelationId::CABECERA);

    $carga = DB::table('jobs')->value('payload');

    expect($carga)->toContain($id)
        ->not->toContain('127.0.0.1')
        ->not->toContain('Navegador-que-no-debe-viajar')
        ->and(RegistroAuditoria::sole()->ip)->toBe('127.0.0.1')
        ->and(RegistroAuditoria::sole()->user_agent)->toBe('Navegador-que-no-debe-viajar');
});

it('es inmutable por Eloquent y también en la base', function () {
    $registro = $this->bitacora->registrar('lote.bloqueado', $this->usuario->id, 'lote', 1, despues: ['motivo' => 'Alerta']);

    expect(fn () => $registro->forceFill(['accion' => 'lote.desbloqueado'])->save())->toThrow(AuditoriaInmutable::class)
        ->and(fn () => $registro->delete())->toThrow(AuditoriaInmutable::class)
        ->and(fn () => DB::table('auditoria')->where('id', $registro->id)->update(['accion' => 'lote.desbloqueado']))->toThrow(QueryException::class, 'inmutable')
        ->and(fn () => DB::table('auditoria')->where('id', $registro->id)->delete())->toThrow(QueryException::class, 'inmutable');

    expect(RegistroAuditoria::sole()->accion)->toBe('lote.bloqueado');
});

it('no deja entrar secretos, el documento de identidad ni datos de contacto, en ningún nivel', function (array $despues) {
    expect(fn () => $this->bitacora->registrar('usuario.actualizado', $this->usuario->id, 'usuario', $this->usuario->id, despues: $despues))
        ->toThrow(DatoProhibidoEnAuditoria::class);

    expect(RegistroAuditoria::count())->toBe(0);
})->with([
    'contraseña' => [['password' => 'x']],
    'contraseña anidada' => [['cambios' => ['Password_Nuevo' => 'x']]],
    'token' => [['remember_token' => 'x']],
    'documento cifrado' => [['numero_documento' => '1000']],
    'huella del documento' => [['numero_documento_hash' => 'abc']],
    'correo anidado' => [['cliente' => [['Email' => 'a@b.co']]]],
    'teléfono' => [['telefono' => '3001234567']],
]);

it('no deja entrar objetos: ni un modelo, ni una colección, ni un objeto suelto', function (Closure $valor) {
    expect(fn () => $this->bitacora->registrar('usuario.actualizado', $this->usuario->id, 'usuario', 1, despues: ['datos' => $valor()]))
        ->toThrow(DatoProhibidoEnAuditoria::class, 'objeto');

    expect(RegistroAuditoria::count())->toBe(0);
})->with([
    'modelo' => [fn () => User::query()->first()],
    'colección' => [fn () => collect(['precio' => 1])],
    'objeto suelto' => [fn () => (object) ['precio' => 1]],
]);

it('rechaza nombres de acción, modelo o id que no caben en sus columnas', function (string $accion, string $modelo, string $modeloId) {
    expect(fn () => $this->bitacora->registrar($accion, null, $modelo, $modeloId))->toThrow(DatoProhibidoEnAuditoria::class);
})->with([
    'acción de 61' => ['lote.'.str_repeat('a', 56), 'lote', '1'],
    'modelo de 41' => ['lote.bloqueado', str_repeat('a', 41), '1'],
    'modelo con mayúsculas' => ['lote.bloqueado', 'Lote', '1'],
    'modelo con punto' => ['lote.bloqueado', 'App.Lote', '1'],
    'id de 41' => ['lote.bloqueado', 'lote', str_repeat('9', 41)],
]);

it('acepta justo los largos de las columnas', function () {
    $this->bitacora->registrar('lote.'.str_repeat('a', 55), null, str_repeat('a', 40), str_repeat('9', 40));

    expect(RegistroAuditoria::count())->toBe(1);
});

it('sí deja entrar claves que solo se parecen a las prohibidas', function () {
    $this->bitacora->registrar('movimiento.registrado', $this->usuario->id, 'movimiento', 1, despues: ['documento_tipo' => 'factura', 'tipo_documento' => 'CC']);

    expect(RegistroAuditoria::sole()->despues_json)->toBe(['documento_tipo' => 'factura', 'tipo_documento' => 'CC']);
});

it('exige que la acción tenga la forma entidad.evento', function (string $accion) {
    expect(fn () => $this->bitacora->registrar($accion, null, 'lote', 1))->toThrow(DatoProhibidoEnAuditoria::class);
})->with(['bloqueo', 'Lote.Bloqueado', 'lote.bloqueado; DROP', '.bloqueado', 'lote.']);

it('si la acción se revierte, su auditoría también', function () {
    try {
        DB::transaction(function () {
            $this->bitacora->registrar('lote.bloqueado', $this->usuario->id, 'lote', 1);

            throw new RuntimeException('falla después de auditar');
        });
    } catch (RuntimeException) {
    }

    expect(RegistroAuditoria::count())->toBe(0);
});

it('cada droguería ve solo su bitácora, y sin droguería actual no se escribe ni se lee', function () {
    $this->bitacora->registrar('lote.bloqueado', null, 'lote', 1);

    enDrogueria();
    $this->bitacora->registrar('lote.bloqueado', null, 'lote', 2);

    expect(RegistroAuditoria::pluck('modelo_id')->all())->toBe(['2']);

    app()->forgetInstance(DrogueriaActual::class);

    expect(fn () => $this->bitacora->registrar('lote.bloqueado', null, 'lote', 3))->toThrow(SinDrogueriaActual::class)
        ->and(fn () => RegistroAuditoria::count())->toThrow(SinDrogueriaActual::class);
});
