<?php

use App\Support\Trazabilidad\AsignarCorrelationId;
use App\Support\Trazabilidad\CorrelationId;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\TestHandler;

/*
 * El correlation_id de cada petición (HU-00, regla 15 del CLAUDE.md).
 */

const CORRELATION_UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

it('cada respuesta trae su correlation_id, uno distinto por petición', function () {
    $primera = $this->get('/up')->headers->get(AsignarCorrelationId::CABECERA);
    $segunda = $this->get('/up')->headers->get(AsignarCorrelationId::CABECERA);

    expect($primera)->toMatch(CORRELATION_UUID)
        ->and($segunda)->toMatch(CORRELATION_UUID)
        ->and($primera)->not->toBe($segunda);
});

it('ignora el correlation_id que mande el cliente', function () {
    $impuesto = '00000000-0000-0000-0000-000000000000';

    $devuelto = $this->withHeaders([AsignarCorrelationId::CABECERA => $impuesto])->get('/up')->headers->get(AsignarCorrelationId::CABECERA);

    expect($devuelto)->toMatch(CORRELATION_UUID)->not->toBe($impuesto);
});

it('cada línea de log lleva el correlation_id, y no la IP ni el navegador', function () {
    config(['logging.channels.prueba' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);

    Route::get('/_prueba/log', function () {
        Log::channel('prueba')->info('algo pasó');

        return 'ok';
    });

    $id = $this->get('/_prueba/log')->headers->get(AsignarCorrelationId::CABECERA);

    $registro = Log::channel('prueba')->getLogger()->getHandlers()[0]->getRecords()[0];

    expect($registro->extra[CorrelationId::CLAVE] ?? null)->toBe($id)
        ->and(json_encode([$registro->extra, $registro->context]))->not->toContain('127.0.0.1');
});

it('un job lleva el correlation_id de la petición que lo despachó', function () {
    config(['queue.default' => 'database']);

    $id = CorrelationId::iniciar();

    dispatch(function () {
        cache()->put('correlation_del_job', CorrelationId::actual());
    });

    // El worker es otro proceso en producción: aquí se olvida el contexto para
    // que lo único que pueda traer el id de vuelta sea el job.
    Context::flush();

    Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true]);

    expect(cache()->get('correlation_del_job'))->toBe($id);
});

it('fuera de una petición nace uno y se mantiene mientras dure el contexto', function () {
    Context::flush();

    $primero = CorrelationId::actual();

    expect($primero)->toMatch(CORRELATION_UUID)
        ->and(CorrelationId::actual())->toBe($primero);
});
