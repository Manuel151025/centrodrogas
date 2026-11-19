<?php

/*
 * El regente reclasificando un medicamento como de control especial, en su
 * propio proceso PHP y con su propia conexión a MySQL: lo publicado sale de
 * la tienda (bloquea el producto). Lo lanza BloqueoMaestroProductoTest; no se
 * corre a mano.
 *
 * Argumentos: droguería, regente, maestro, versión vista e instante de
 * arranque (microtime). Imprime «clasificado», «desactualizado» o «error: …».
 */

use App\Modules\Catalogo\Actions\ClasificarMedicamento;
use App\Modules\Catalogo\Exceptions\ClasificacionRechazada;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $drogueriaId, $userId, $maestroId, $version, $arranque] = $argv;

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El clasificador de prueba solo corre contra una base de pruebas.');
    exit(2);
}

app(DrogueriaActual::class)->establecer((int) $drogueriaId);
DB::connection()->getPdo();

while (microtime(true) < (float) $arranque) {
    usleep(100);
}

try {
    app(ClasificarMedicamento::class)->handle((int) $maestroId, (int) $version, CondicionVenta::ControlEspecial, false, null, (int) $userId);
    echo 'clasificado';
} catch (ClasificacionRechazada $e) {
    echo 'desactualizado';
} catch (Throwable $e) {
    echo 'error: '.$e::class.': '.$e->getMessage();
}
