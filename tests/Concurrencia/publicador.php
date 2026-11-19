<?php

/*
 * El administrador publicando un producto en la tienda, en su propio proceso
 * PHP y con su propia conexión a MySQL. Lo lanza BloqueoMaestroProductoTest;
 * no se corre a mano.
 *
 * Argumentos: droguería, usuario, producto, versión vista e instante de
 * arranque (microtime). Imprime «publicado», «negado» (el motor no lo deja),
 * «desactualizado» o «error: …».
 */

use App\Modules\Catalogo\Actions\PublicarProducto;
use App\Modules\Catalogo\Exceptions\PublicacionRechazada;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $drogueriaId, $userId, $productoId, $version, $arranque] = $argv;

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El publicador de prueba solo corre contra una base de pruebas.');
    exit(2);
}

app(DrogueriaActual::class)->establecer((int) $drogueriaId);
DB::connection()->getPdo();

while (microtime(true) < (float) $arranque) {
    usleep(100);
}

try {
    app(PublicarProducto::class)->handle((int) $productoId, (int) $version, true, true, (int) $userId);
    echo 'publicado';
} catch (PublicacionRechazada $e) {
    echo $e->campo === 'version' ? 'desactualizado' : 'negado';
} catch (Throwable $e) {
    echo 'error: '.$e::class.': '.$e->getMessage();
}
