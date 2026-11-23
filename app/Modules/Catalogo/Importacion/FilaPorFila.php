<?php

namespace App\Modules\Catalogo\Importacion;

use App\Modules\Catalogo\Models\ImportacionFila;
use Closure;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Una fila de una importación en su propia transacción, con la fila
 * bloqueada: al importarla (HU-05.3) y al deshacerla (HU-05.4).
 *
 * - Lo que hace la fila queda entero con su resultado, o no queda.
 * - Si otro job de la misma lista ya la hizo, este espera el bloqueo y la
 *   encuentra hecha (`$pendiente` dice que no): ninguna fila se hace dos
 *   veces (tests/Concurrencia/ImportacionConcurrenteTest).
 * - Un error del sistema no detiene la lista: la fila queda como diga
 *   `$siFalla` y se sigue. Al log van la clase y el código, no el mensaje,
 *   que puede llevar el SQL con valores.
 * - Solo los errores pasajeros (un deadlock, una espera de bloqueo, la
 *   conexión caída) suben: el job se reintenta y repite la fila.
 */
final class FilaPorFila
{
    use DetectsConcurrencyErrors, DetectsLostConnections;

    /**
     * @param  string  $paso  «importar» o «deshacer», para el log
     * @param  Closure(ImportacionFila): bool  $pendiente  si todavía hay que hacerla
     * @param  Closure(ImportacionFila): void  $hacer
     * @param  Closure(ImportacionFila): void  $siFalla  cómo queda si un error del sistema la deshizo
     */
    public function procesar(int $importacionId, string $paso, int $filaId, Closure $pendiente, Closure $hacer, Closure $siFalla): void
    {
        try {
            DB::transaction(function () use ($filaId, $pendiente, $hacer): void {
                $fila = ImportacionFila::query()->lockForUpdate()->find($filaId);
                if ($fila !== null && $pendiente($fila)) {
                    $hacer($fila);
                }
            });
        } catch (Throwable $error) {
            if ($this->causedByConcurrencyError($error) || $this->causedByLostConnection($error)) {
                throw $error;
            }
            Log::error('Una fila de una lista de productos no se pudo procesar.', [
                'importacion_id' => $importacionId,
                'paso' => $paso,
                'fila_id' => $filaId,
                'error' => $error::class,
                'codigo' => $error->getCode(),
            ]);
            DB::transaction(function () use ($filaId, $pendiente, $siFalla): void {
                $fila = ImportacionFila::query()->lockForUpdate()->find($filaId);
                if ($fila !== null && $pendiente($fila)) {
                    $siFalla($fila);
                }
            });
        }
    }
}
