<?php

/*
 * El administrador cambiando el precio de un producto, en su propio proceso
 * PHP y con su propia conexión a MySQL. Lo lanza BloqueoMaestroProductoTest;
 * no se corre a mano.
 *
 * Argumentos: droguería, usuario, producto, versión vista, precio e instante
 * de arranque (microtime). Imprime «cambiado», «desactualizado» o «error: …».
 */

use App\Modules\Catalogo\Actions\CambiarPrecio;
use App\Modules\Catalogo\Exceptions\PrecioRechazado;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $drogueriaId, $userId, $productoId, $version, $precio, $arranque] = $argv;

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El cambiador de prueba solo corre contra una base de pruebas.');
    exit(2);
}

app(DrogueriaActual::class)->establecer((int) $drogueriaId);
DB::connection()->getPdo();

while (microtime(true) < (float) $arranque) {
    usleep(100);
}

try {
    app(CambiarPrecio::class)->handle((int) $productoId, (int) $version, $precio, null, (int) $userId);
    echo 'cambiado';
} catch (PrecioRechazado $e) {
    echo $e->campo === 'version' ? 'desactualizado' : 'error: '.$e->getMessage();
} catch (Throwable $e) {
    echo 'error: '.$e::class.': '.$e->getMessage();
}
