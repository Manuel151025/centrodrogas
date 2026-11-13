<?php

/*
 * Un administrador activando un medicamento, en su propio proceso PHP y con
 * su propia conexión a MySQL. La lanza ActivacionConcurrenteTest; no se corre
 * a mano.
 *
 * Argumentos: droguería, administrador, maestro, precio e instante de
 * arranque (microtime). Todos esperan el mismo arranque, para competir.
 *
 * Imprime «activado», «ya_activo» o «error: …».
 */

use App\Modules\Catalogo\Actions\ActivarProductoDesdeMaestro;
use App\Modules\Catalogo\Exceptions\ActivacionRechazada;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $drogueriaId, $administradorId, $maestroId, $precio, $arranque] = $argv;

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El activador de prueba solo corre contra una base de pruebas.');
    exit(2);
}

app(DrogueriaActual::class)->establecer((int) $drogueriaId);
DB::connection()->getPdo();

while (microtime(true) < (float) $arranque) {
    usleep(100);
}

try {
    app(ActivarProductoDesdeMaestro::class)->handle((int) $maestroId, $precio, (int) $administradorId);
    echo 'activado';
} catch (ActivacionRechazada $rechazo) {
    echo $rechazo->campo === 'maestro' ? 'ya_activo' : 'error: '.$rechazo->getMessage();
} catch (Throwable $e) {
    echo 'error: '.$e::class.': '.$e->getMessage();
}
