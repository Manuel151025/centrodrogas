<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Enums\AccionDeFila;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\ImportacionFila;
use Illuminate\Support\Collection;

/**
 * Lo que se muestra del análisis de una lista antes de confirmar (HU-05.2,
 * criterio 7; riesgo S3-2): cuántas filas hacen cada cosa, cuántos precios
 * suben y cuántos bajan, y las filas para revisar y con error.
 */
final class AnalisisDeLista
{
    /** Cuántas filas de cada lista se muestran en la pantalla; el reporte completo es HU-05.3. */
    public const FILAS_POR_LISTA = 100;

    public function importacion(int $importacionId): ?Importacion
    {
        return Importacion::query()->find($importacionId);
    }

    /**
     * @return array{porAccion: array<string, int>, suben: int, bajan: int}
     */
    public function resumen(int $importacionId): array
    {
        $porAccion = array_fill_keys(array_map(fn (AccionDeFila $a): string => $a->value, AccionDeFila::cases()), 0);
        foreach (ImportacionFila::query()->where('importacion_id', $importacionId)
            ->selectRaw('accion, count(*) as total')->groupBy('accion')->pluck('total', 'accion') as $accion => $total) {
            $porAccion[$accion] = (int) $total;
        }

        // El precio nuevo, de la fila ya interpretada, contra el que tiene el producto.
        $nuevo = "CAST(JSON_UNQUOTE(JSON_EXTRACT(valores, '$.precio')) AS DECIMAL(12,2))";
        $cambios = ImportacionFila::query()->where('importacion_id', $importacionId)
            ->where('accion', AccionDeFila::Actualizar->value)
            ->selectRaw("sum({$nuevo} > precio_actual) as suben, sum({$nuevo} < precio_actual) as bajan")
            ->first();

        return [
            'porAccion' => $porAccion,
            'suben' => (int) ($cambios->suben ?? 0),
            'bajan' => (int) ($cambios->bajan ?? 0),
        ];
    }

    /** Cuántas filas ya se importaron: el avance de la importación (HU-05.3). */
    public function conResultado(int $importacionId): int
    {
        return ImportacionFila::query()->where('importacion_id', $importacionId)->whereNotNull('resultado')->count();
    }

    /** @return Collection<int, ImportacionFila> */
    public function filas(int $importacionId, AccionDeFila $accion): Collection
    {
        return ImportacionFila::query()->where('importacion_id', $importacionId)
            ->where('accion', $accion->value)
            ->orderBy('numero')
            ->limit(self::FILAS_POR_LISTA)
            ->get();
    }
}
