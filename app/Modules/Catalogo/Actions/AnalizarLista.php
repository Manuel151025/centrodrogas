<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Jobs\AnalizarListaJob;
use App\Modules\Catalogo\Models\Importacion;
use App\Support\Autorizacion\Firmante;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Support\Facades\DB;

/**
 * El administrador pide saber qué haría cada fila de la lista completa
 * (HU-05.2). Leer 5 000 filas y buscarlas en el maestro tarda más de un
 * segundo: va a la cola (regla 4 del CLAUDE.md), por tramos. La pantalla
 * muestra el avance mientras tanto.
 *
 * - Exige el mapeo guardado (la vista previa, HU-05.1): se analiza exactamente
 *   lo que se vio.
 * - Cada análisis recibe un número nuevo: un job de un análisis anterior que
 *   siga vivo ya no guarda nada (AnalizarListaJob).
 * - El job se encola dentro de la misma transacción: en producción la cola es
 *   la base de datos (doc 11), así que el estado «analizando» y su job se
 *   guardan juntos o ninguno.
 * - Un análisis detenido (Importacion::analisisDetenido: el worker se cayó, el
 *   job se perdió) se puede volver a lanzar; uno que avanza, no.
 */
final class AnalizarLista
{
    public function __construct(
        private readonly Firmante $firmante,
        private readonly DrogueriaActual $drogueria,
    ) {}

    /** @throws ListaRechazada */
    public function handle(int $importacionId, int $userId): Importacion
    {
        $this->firmante->exigir($userId, 'Solo el administrador importa listas de productos.', 'productos.crear', 'precios.editar');

        return DB::transaction(function () use ($importacionId): Importacion {
            $importacion = Importacion::query()->lockForUpdate()->find($importacionId);
            if ($importacion === null || $importacion->archivo_ruta === null || ! ($importacion->estado->editable() || $importacion->analisisDetenido())) {
                throw ListaRechazada::archivo($importacion?->estado === EstadoImportacion::Analizando
                    ? 'La lista ya se está analizando.'
                    : 'Esa lista ya no está disponible: súbala otra vez.');
            }
            if ($importacion->mapeo === null || $importacion->mapeo === []) {
                throw ListaRechazada::dato('mapeo', 'Primero diga qué columna es cada dato y vea cómo quedaría.');
            }

            $importacion->forceFill([
                'estado' => EstadoImportacion::Analizando,
                'analisis' => $importacion->analisis + 1,
                'filas_analizadas' => 0,
                'error_analisis' => null,
            ])->save();

            AnalizarListaJob::dispatch($importacion->id, $this->drogueria->id(), $importacion->analisis);

            return $importacion;
        });
    }
}
