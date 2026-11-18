<?php

/*
 * Una caja vendiendo un ticket, en su propio proceso PHP y con su propia
 * conexión a MySQL. La lanza VentaConcurrenteTest; no se corre a mano.
 *
 * Argumentos: droguería, cajero, número de caja, instante de arranque
 * (microtime) y las líneas del ticket como "producto:unidades,producto:unidades".
 * Todas las cajas esperan el mismo arranque antes de vender, para competir.
 *
 * Imprime "vendio", "sin_stock" o "error: ...", seguido de "|a_tiempo" o
 * "|tarde" según haya llegado o no antes del arranque. Si no alcanzó y el
 * producto tiene unidades fuera de la venta por vida útil, "sin_stock(fuera:N)".
 */

use App\Modules\Inventario\Actions\DescontarPorFefo;
use App\Modules\Inventario\Exceptions\StockInsuficiente;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $drogueriaId, $cajeroId, $caja, $arranque, $ticket] = $argv;

// Esta caja descuenta inventario: nunca contra una base que no sea de pruebas.
if (! str_contains((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, 'La caja de prueba solo corre contra una base de pruebas.');
    exit(2);
}

$lineas = [];
foreach (explode(',', $ticket) as $linea) {
    [$producto, $unidades] = explode(':', $linea);
    $lineas[(int) $producto] = (int) $unidades;
}

app(DrogueriaActual::class)->establecer((int) $drogueriaId);
DB::connection()->getPdo();

$aTiempo = microtime(true) < (float) $arranque;
while (microtime(true) < (float) $arranque) {
    usleep(100);
}

try {
    app(DescontarPorFefo::class)->handle($lineas, new DateTimeImmutable('2026-10-26'), (int) $cajeroId, 'venta_mostrador', "CAJA-{$caja}");
    $resultado = 'vendio';
} catch (StockInsuficiente $e) {
    $resultado = 'sin_stock'.($e->fueraDeVenta > 0 ? "(fuera:{$e->fueraDeVenta})" : '');
} catch (Throwable $e) {
    $resultado = 'error: '.$e::class.': '.$e->getMessage();
}

echo $resultado.'|'.($aTiempo ? 'a_tiempo' : 'tarde');
