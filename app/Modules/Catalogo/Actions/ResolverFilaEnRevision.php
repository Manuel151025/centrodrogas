<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Data\CumYRegistro;
use App\Modules\Catalogo\Enums\AccionDeFila;
use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\ClasificadorDeFilas;
use App\Modules\Catalogo\Importacion\FilaDeLista;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\ImportacionFila;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * El administrador resuelve una fila que se parece a un medicamento (HU-05.2,
 * criterio 3; riesgo S3-1). Cuatro salidas:
 *
 * - **Es uno de los parecidos** que se mostraron.
 * - **Es otro medicamento:** el administrador escribe su CUM y vale cualquiera
 *   del maestro visible, también uno que no estaba entre los parecidos (los
 *   parecidos son como mucho cinco, y el que es puede no estar). En las dos,
 *   la fila se clasifica como si la hubiera traído su CUM, con la misma regla
 *   (ClasificadorDeFilas::conMaestro) y contando lo que traen las demás filas.
 * - **No es un medicamento:** se creará como producto no farmacéutico. La
 *   confirmación es esa, «no es un medicamento», no «no es ninguno de estos»:
 *   lo que quedará en la bitácora tiene que ser lo que la persona confirmó.
 *   HU-05.3 lo crea con CrearProductoNoFarmaceutico pasándole los parecidos
 *   como confirmados, y le atribuye la confirmación a quien la resolvió
 *   (`resuelto_por`). Hace falta su categoría.
 * - **No importarla:** `omitida`.
 *
 * Solo sobre filas en revisión de una lista analizada y sin importar. Toca la
 * importación: la limpieza diaria no cancela una lista que alguien está
 * revisando.
 */
final class ResolverFilaEnRevision
{
    public const ES_EL_MAESTRO = 'maestro';

    public const ES_OTRO_MEDICAMENTO = 'cum';

    public const NO_ES_MEDICAMENTO = 'no_es_medicamento';

    public const OMITIR = 'omitir';

    public function __construct(
        private readonly Firmante $firmante,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * @param  int|string|null  $cual  el id del medicamento elegido (ES_EL_MAESTRO) o el CUM escrito (ES_OTRO_MEDICAMENTO)
     *
     * @throws ListaRechazada
     */
    public function handle(int $importacionId, int $filaId, string $decision, int|string|null $cual, int $userId): ImportacionFila
    {
        $this->firmante->exigir($userId, 'Solo el administrador importa listas de productos.', 'productos.crear', 'precios.editar');

        return DB::transaction(function () use ($importacionId, $filaId, $decision, $cual, $userId): ImportacionFila {
            $importacion = Importacion::query()->lockForUpdate()->find($importacionId);
            if ($importacion === null || $importacion->estado !== EstadoImportacion::Analizada) {
                throw ListaRechazada::archivo('Esa lista ya no está para revisar: vuelva a analizarla.');
            }
            $fila = ImportacionFila::query()->where('importacion_id', $importacion->id)->lockForUpdate()->find($filaId);
            if ($fila === null || $fila->accion !== AccionDeFila::Revisar) {
                throw ListaRechazada::dato('revision', 'Esa fila ya no está para revisar.');
            }

            match ($decision) {
                self::ES_EL_MAESTRO => $this->esElMaestro($fila, $this->deLosParecidos($fila, $cual)),
                self::ES_OTRO_MEDICAMENTO => $this->esElMaestro($fila, $this->porCum((string) $cual)),
                self::NO_ES_MEDICAMENTO => $this->noEsMedicamento($fila),
                self::OMITIR => $fila->forceFill(['accion' => AccionDeFila::Omitida])->save(),
                default => throw ListaRechazada::dato('revision', 'Elija qué hacer con la fila.'),
            };

            $fila->forceFill(['resuelto_por' => $userId, 'resuelto_at' => now()])->save();
            $importacion->touch();

            // Lo que la persona decidió y lo que vio, en la tabla inmutable: «no es un medicamento»
            // queda aunque la fila fuera a revisión por una dosis o una forma, sin parecidos (S3-1).
            $this->bitacora->registrar('importacion.fila_resuelta', $userId, 'importacion', $importacion->id, despues: [
                'fila' => $fila->numero,
                'nombre' => $fila->valores['nombre'] ?? null,
                'decision' => $decision,
                'motivo' => $fila->motivo,
                'parecidos' => array_column($fila->parecidos ?? [], 'cum'),
                'accion' => $fila->accion->value,
                'catalogo_maestro_id' => $fila->catalogo_maestro_id,
            ]);

            return $fila->refresh();
        });
    }

    private function deLosParecidos(ImportacionFila $fila, int|string|null $maestroId): CatalogoMaestro
    {
        $permitidos = array_column($fila->parecidos ?? [], 'id');
        if (! is_numeric($maestroId) || ! in_array((int) $maestroId, $permitidos, true)) {
            throw ListaRechazada::dato('revision', 'Elija uno de los medicamentos que se muestran, o escriba el CUM si es otro.');
        }

        return CatalogoMaestro::query()->find((int) $maestroId)
            ?? throw ListaRechazada::dato('revision', 'Ese medicamento ya no está en el maestro.');
    }

    private function porCum(string $escrito): CatalogoMaestro
    {
        $cum = (string) preg_replace('/\s+/', '', $escrito);
        if (preg_match('/^\d{1,12}-\d{1,3}$/', $cum) !== 1) {
            throw ListaRechazada::dato('revision', 'El CUM se escribe como expediente-consecutivo, por ejemplo 20077715-1.');
        }
        try {
            return app(ClasificadorDeFilas::class)->maestroPorCum(CumYRegistro::cum($cum));
        } catch (InvalidArgumentException $error) {
            throw ListaRechazada::dato('revision', $error->getMessage());
        }
    }

    private function esElMaestro(ImportacionFila $fila, CatalogoMaestro $maestro): void
    {
        // Lo que ya traen las demás filas cuenta: dos filas no pueden ser el mismo producto.
        $yaUsados = [];
        $otras = ImportacionFila::query()->where('importacion_id', $fila->importacion_id)->whereKeyNot($fila->id)
            ->where(fn ($q) => $q->whereNotNull('catalogo_maestro_id')->orWhereNotNull('producto_id'))
            ->orderBy('numero')
            ->get(['numero', 'catalogo_maestro_id', 'producto_id']);
        foreach ($otras as $otra) {
            if ($otra->producto_id !== null) {
                $yaUsados["producto:{$otra->producto_id}"] ??= $otra->numero;
            }
            if ($otra->catalogo_maestro_id !== null) {
                $yaUsados["maestro:{$otra->catalogo_maestro_id}"] ??= $otra->numero;
            }
        }

        $clasificador = app(ClasificadorDeFilas::class);
        $clasificador->recordar($yaUsados);
        $clasificada = $clasificador->conMaestro(new FilaDeLista($fila->numero, $fila->valores, $fila->originales, [], $fila->categoria_id), $maestro);
        $fila->forceFill([
            'accion' => $clasificada->accion,
            'errores' => $clasificada->errores === [] ? null : $clasificada->errores,
            'catalogo_maestro_id' => $clasificada->maestroId,
            'producto_id' => $clasificada->productoId,
            'precio_actual' => $clasificada->precioActual,
        ])->save();
    }

    private function noEsMedicamento(ImportacionFila $fila): void
    {
        if ($fila->categoria_id === null) {
            throw ListaRechazada::dato('revision', 'Para crearla hace falta su categoría: asigne la columna o elija una categoría por defecto y vuelva a analizar.');
        }
        $fila->forceFill(['accion' => AccionDeFila::Crear])->save();
    }
}
