<?php

/*
 * El regente registrando una baja por vencimiento, en su propio proceso PHP y
 * con su propia conexión a MySQL. La lanza VencimientoConcurrenteTest; no se
 * corre a mano.
 *
 * Argumentos: droguería, regente, lote, versión que vio, clave, día de hoy
 * (Y-m-d) e instante de arranque (microtime). Imprime «acta:<id>» o «error: …».
 */

use App\Modules\Inventario\Actions\DarDeBajaPorVencimiento;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $drogueriaId, $userId, $loteId, $version, $clave, $hoy, $arranque] = $argv;

if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'El bajador de prueba solo corre contra una base de pruebas.');
    exit(2);
}

app(DrogueriaActual::class)->establecer((int) $drogueriaId);
DB::connection()->getPdo();

while (microtime(true) < (float) $arranque) {
    usleep(100);
}

try {
    $acta = app(DarDeBajaPorVencimiento::class)->handle([(int) $loteId => (int) $version], 'Ecoresiduos del Sur', 'CDF-1', $hoy, $clave, (int) $userId, new DateTimeImmutable($hoy.' 10:00'));
    echo 'acta:'.$acta->id;
} catch (Throwable $e) {
    echo 'error: '.$e::class.': '.$e->getMessage();
}
