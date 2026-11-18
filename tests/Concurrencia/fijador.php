<?php

/*
 * Alguien fijando el stock mínimo de un producto, en su propio proceso PHP y
 * con su propia conexión a MySQL. La lanza MinimoConcurrenteTest; no se corre
 * a mano.
 *
 * Argumentos: droguería, usuario, producto, mínimo, versión que vio e
 * instante de arranque (microtime). Imprime «fijado», «choque» (otra persona
 * lo cambió) o «error: …».
 */

use App\Modules\Inventario\Actions\FijarStockMinimo;
use App\Modules\Inventario\Exceptions\MinimoRechazado;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $drogueriaId, $userId, $productoId, $minimo, $version, $arranque] = $argv;

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El fijador de prueba solo corre contra una base de pruebas.');
    exit(2);
}

app(DrogueriaActual::class)->establecer((int) $drogueriaId);
DB::connection()->getPdo();

while (microtime(true) < (float) $arranque) {
    usleep(100);
}

try {
    app(FijarStockMinimo::class)->handle((int) $productoId, (int) $minimo, (int) $version, (int) $userId);
    echo 'fijado';
} catch (MinimoRechazado $e) {
    echo $e->conflicto ? 'choque' : 'error: '.$e->getMessage();
} catch (Throwable $e) {
    echo 'error: '.$e::class.': '.$e->getMessage();
}
