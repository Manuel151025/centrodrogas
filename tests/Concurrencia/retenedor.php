<?php

/*
 * Retiene un lote con FOR UPDATE unos segundos, sin cambiarlo, para que los
 * procesos que arrancan durante la espera hagan fila detrás del bloqueo y se
 * crucen de verdad. Lo lanza AjusteConcurrenteTest; no se corre a mano.
 *
 * Argumentos: id de la fila, instante de arranque (microtime), segundos de
 * espera y, opcional, la tabla (`lotes` por omisión, o `catalogo_maestro`).
 * Imprime «retenido».
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $filaId, $arranque, $espera] = $argv;
$tabla = $argv[4] ?? 'lotes';
if (! in_array($tabla, ['lotes', 'catalogo_maestro'], true)) {
    fwrite(STDERR, "Tabla no permitida: {$tabla}");
    exit(2);
}

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El retenedor de prueba solo corre contra una base de pruebas.');
    exit(2);
}

DB::connection()->getPdo();
while (microtime(true) < (float) $arranque) {
    usleep(100);
}

DB::transaction(function () use ($filaId, $espera, $tabla): void {
    DB::selectOne("select id from {$tabla} where id = ? for update", [(int) $filaId]);
    usleep((int) ((float) $espera * 1_000_000));
});

echo 'retenido';
