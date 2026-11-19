<?php

namespace App\Modules\Catalogo\Importacion;

use App\Modules\Catalogo\Models\AvisoInvima;
use App\Modules\Catalogo\Models\Producto;
use Illuminate\Support\Facades\DB;

/**
 * Crea los avisos para el regente cuando la importación encuentra que el
 * INVIMA cambió el estado del registro de una presentación o que dejó de
 * figurar (HU-03.5, criterio 3). El maestro es de todas las droguerías; los
 * productos no: cada droguería que tenga un producto vigente con esa
 * presentación recibe su aviso. Lo que ninguna droguería vende no avisa.
 */
final class AvisosDelInvima
{
    /**
     * @param  array<int, array{antes: array<string, mixed>, despues: array<string, mixed>}>  $cambios  [maestro_id => cambio]
     */
    public function crear(string $tipo, array $cambios): int
    {
        if ($cambios === []) {
            return 0;
        }

        // Todas las droguerías: la importación corre en nombre de una, pero el maestro es de todas.
        $productos = Producto::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereIn('catalogo_maestro_id', array_keys($cambios))
            ->get(['id', 'drogueria_id', 'catalogo_maestro_id']);

        $ahora = now();
        $filas = $productos->map(fn (Producto $producto): array => [
            'drogueria_id' => $producto->drogueria_id,
            'catalogo_maestro_id' => $producto->catalogo_maestro_id,
            'producto_id' => $producto->id,
            'tipo' => $tipo,
            'antes_json' => json_encode($cambios[$producto->catalogo_maestro_id]['antes'], JSON_UNESCAPED_UNICODE),
            'despues_json' => json_encode($cambios[$producto->catalogo_maestro_id]['despues'], JSON_UNESCAPED_UNICODE),
            'created_at' => $ahora,
        ])->all();

        foreach (array_chunk($filas, 500) as $grupo) {
            DB::table('avisos_invima')->insert($grupo);
        }

        return count($filas);
    }

    /**
     * Las presentaciones que vuelven a figurar: sus avisos de ausencia que nadie
     * ha visto ya no son ciertos y se dan por resueltos, en todas las
     * droguerías. Los ya vistos quedan como estaban: son historia.
     *
     * @param  list<int>  $maestroIds
     */
    public function resolverAusencias(array $maestroIds): void
    {
        if ($maestroIds === []) {
            return;
        }

        DB::table('avisos_invima')
            ->whereIn('catalogo_maestro_id', $maestroIds)
            ->where('tipo', AvisoInvima::AUSENTE)
            ->whereNull('visto_at')
            ->whereNull('resuelto_at')
            ->update(['resuelto_at' => now()]);
    }
}
