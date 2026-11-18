<?php

/*
 * Retiene un lote con FOR UPDATE unos segundos, sin cambiarlo, para que los
 * procesos que arrancan durante la espera hagan fila detrás del bloqueo y se
 * crucen de verdad. Lo lanza AjusteConcurrenteTest; no se corre a mano.
 *
 * Argumentos: lote, instante de arranque (microtime) y segundos de espera.
 * Imprime «retenido».
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $loteId, $arranque, $espera] = $argv;

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El retenedor de prueba solo corre contra una base de pruebas.');
    exit(2);
}

DB::connection()->getPdo();
while (microtime(true) < (float) $arranque) {
    usleep(100);
}

DB::transaction(function () use ($loteId, $espera): void {
    DB::selectOne('select id from lotes where id = ? for update', [(int) $loteId]);
    usleep((int) ((float) $espera * 1_000_000));
});

echo 'retenido';
