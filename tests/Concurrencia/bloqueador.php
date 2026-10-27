<?php

/*
 * Un regente bloqueando un lote mientras una caja intenta venderlo. Lo lanza
 * VentaConcurrenteTest; no se corre a mano.
 *
 * En el instante de arranque toma el lote con FOR UPDATE, espera los segundos
 * indicados con el bloqueo puesto, lo marca bloqueado y confirma. La caja, que
 * arranca durante esa espera, ya leyó el lote como disponible en su primer
 * paso y tiene que encontrarlo bloqueado en el segundo.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $loteId, $arranque, $espera] = $argv;

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El bloqueador de prueba solo corre contra una base de pruebas.');
    exit(2);
}

DB::connection()->getPdo();
while (microtime(true) < (float) $arranque) {
    usleep(100);
}

DB::transaction(function () use ($loteId, $espera): void {
    DB::selectOne('select id from lotes where id = ? for update', [(int) $loteId]);
    usleep((int) ((float) $espera * 1_000_000));
    DB::update("update lotes set estado = 'bloqueado', motivo_bloqueo = 'Alerta de prueba' where id = ?", [(int) $loteId]);
});

echo 'bloqueado';
