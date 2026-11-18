<?php

/*
 * Alguien que recibe mercancía asociando un código de barras a un producto, en
 * su propio proceso PHP y con su propia conexión a MySQL. La lanza
 * AsociacionConcurrenteTest; no se corre a mano.
 *
 * Argumentos: droguería, usuario, código, producto e instante de arranque
 * (microtime). Todos esperan el mismo arranque, para competir.
 *
 * Imprime «asociado», «de_otro» o «error: …».
 */

use App\Modules\Catalogo\Contracts\CodigoRechazado;
use App\Modules\Catalogo\Contracts\CodigosDeBarras;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $drogueriaId, $userId, $codigo, $productoId, $arranque] = $argv;

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El asociador de prueba solo corre contra una base de pruebas.');
    exit(2);
}

app(DrogueriaActual::class)->establecer((int) $drogueriaId);
DB::connection()->getPdo();

while (microtime(true) < (float) $arranque) {
    usleep(100);
}

try {
    app(CodigosDeBarras::class)->asociar($codigo, (int) $productoId, (int) $userId);
    echo 'asociado';
} catch (CodigoRechazado $rechazo) {
    echo str_contains($rechazo->getMessage(), 'ya es de') ? 'de_otro' : 'error: '.$rechazo->getMessage();
} catch (Throwable $e) {
    echo 'error: '.$e::class.': '.$e->getMessage();
}
