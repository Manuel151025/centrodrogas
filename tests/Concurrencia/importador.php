<?php

/*
 * Un worker importando una lista (ImportarListaJob) o deshaciéndola
 * (DeshacerImportacionJob), en su propio proceso PHP y con su propia conexión
 * a MySQL. Lo lanza ImportacionConcurrenteTest; no se corre a mano.
 *
 * Argumentos: droguería, importación, instante de arranque (microtime) y
 * «importar» o «deshacer». Todos esperan el mismo arranque, para competir por
 * las mismas filas.
 *
 * Imprime «ok», o «error: …».
 */

use App\Modules\Catalogo\Jobs\DeshacerImportacionJob;
use App\Modules\Catalogo\Jobs\ImportarListaJob;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $drogueriaId, $importacionId, $arranque, $que] = $argv;

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El importador de prueba solo corre contra una base de pruebas.');
    exit(2);
}

// El siguiente tramo, si lo hay, no sale a la cola real: este proceso solo corre el suyo.
config(['queue.default' => 'null']);
DB::connection()->getPdo();

while (microtime(true) < (float) $arranque) {
    usleep(100);
}

try {
    $job = $que === 'deshacer'
        ? new DeshacerImportacionJob((int) $importacionId, (int) $drogueriaId)
        : new ImportarListaJob((int) $importacionId, (int) $drogueriaId);
    app()->call([$job, 'handle']);
    echo 'ok';
} catch (Throwable $e) {
    echo 'error: '.$e::class.': '.$e->getMessage();
}
