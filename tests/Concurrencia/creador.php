<?php

/*
 * Un administrador creando un producto no farmacéutico, en su propio proceso
 * PHP y con su propia conexión a MySQL. La lanza CreacionConcurrenteTest; no
 * se corre a mano.
 *
 * Argumentos: droguería, administrador, categoría, nombre e instante de
 * arranque (microtime). Todos esperan el mismo arranque, para competir.
 *
 * Imprime el slug con el que quedó, o «error: …».
 */

use App\Modules\Catalogo\Actions\CrearProductoNoFarmaceutico;
use App\Modules\Catalogo\Data\NuevoProductoNoFarmaceutico;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $drogueriaId, $administradorId, $categoriaId, $nombre, $arranque] = $argv;

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El creador de prueba solo corre contra una base de pruebas.');
    exit(2);
}

app(DrogueriaActual::class)->establecer((int) $drogueriaId);
DB::connection()->getPdo();

while (microtime(true) < (float) $arranque) {
    usleep(100);
}

try {
    echo app(CrearProductoNoFarmaceutico::class)
        ->handle(new NuevoProductoNoFarmaceutico($nombre, null, null, (int) $categoriaId, '45900'), (int) $administradorId)
        ->slug;
} catch (Throwable $e) {
    echo 'error: '.$e::class.': '.$e->getMessage();
}
