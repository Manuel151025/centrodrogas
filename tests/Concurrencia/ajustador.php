<?php

/*
 * Alguien ajustando un lote por conteo físico, en su propio proceso PHP y con
 * su propia conexión a MySQL. La lanza AjusteConcurrenteTest; no se corre a
 * mano.
 *
 * Argumentos: droguería, usuario, lote, diferencia, clave, instante de
 * arranque (microtime) y, opcional, el último ajuste que vio. Imprime
 * «ajustado» o «error: …».
 */

use App\Modules\Inventario\Actions\AjustarLote;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $drogueriaId, $userId, $loteId, $diferencia, $clave, $arranque] = $argv;
$visto = isset($argv[7]) ? (int) $argv[7] : null;

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El ajustador de prueba solo corre contra una base de pruebas.');
    exit(2);
}

app(DrogueriaActual::class)->establecer((int) $drogueriaId);
DB::connection()->getPdo();

while (microtime(true) < (float) $arranque) {
    usleep(100);
}

try {
    app(AjustarLote::class)->handle((int) $loteId, (int) $diferencia, 'Conteo físico de prueba', $clave, (int) $userId, $visto);
    echo 'ajustado';
} catch (Throwable $e) {
    echo 'error: '.$e::class.': '.$e->getMessage();
}
