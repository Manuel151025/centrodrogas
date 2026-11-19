<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Consultas\AdvertenciaControlEspecial;
use App\Modules\Catalogo\Data\ResultadoFusion;
use App\Modules\Catalogo\Exceptions\ReferenciaLocalRechazada;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\DB;

/**
 * El regente confirma que una referencia local ya está en el INVIMA (HU-03.6,
 * criterio 3): la importación encontró su CUM y la propuso.
 *
 * - **El producto.** Una droguería tiene a lo sumo un producto por maestro
 *   (también contando los retirados). Si la del INVIMA no tiene, el de la
 *   local pasa a ella (lotes, movimientos y actas son del producto: no
 *   cambian). Si ya tiene, el de la local tiene que estar retirado (HU-04.9):
 *   se queda con la local, como historia. Si los dos están vivos, no se
 *   fusiona y se dice cómo destrabarlo.
 * - **La clasificación de la del INVIMA, que es de todas las droguerías.**
 *   Si está por clasificar, toma la de la local, con las mismas reglas que al
 *   clasificar (HU-03.2) contra SU principio activo: si contiene uno de la
 *   lista de control especial, o volvió a revisión siendo de control
 *   especial, y la local no es de control especial, no se copia: queda por
 *   clasificar y el regente la clasifica con su motivo. Si ya está
 *   clasificada, se respeta; pero un producto de control especial no pasa en
 *   silencio a otra condición: se rechaza hasta que el regente revise la del
 *   INVIMA. Lo publicado que no deje vender sale de la tienda.
 * - Los códigos de barras pasan a la del INVIMA. La local no se borra: queda
 *   como historia (`fusionada_con`). En la bitácora: la fusión, el cambio de
 *   maestro del producto y la clasificación con su antes y su después.
 */
final class FusionarReferenciaLocal
{
    public function __construct(
        private readonly AdvertenciaControlEspecial $advertencia,
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
        private readonly RetirarPublicacionesInvalidas $retirar,
    ) {}

    public function handle(int $localId, int $userId): ResultadoFusion
    {
        $this->firmante->exigir($userId, 'Solo el regente con registro sanitario vigente fusiona referencias del maestro.', 'maestro.clasificar');

        return DB::transaction(function () use ($localId, $userId): ResultadoFusion {
            // El global scope del maestro ya deja solo las locales de esta droguería.
            $local = CatalogoMaestro::query()
                ->where('origen', CatalogoMaestro::ORIGEN_LOCAL)
                ->lockForUpdate()
                ->findOrFail($localId);
            if ($local->fusion_propuesta_con === null) {
                throw ReferenciaLocalRechazada::noSePuedeFusionar('Esta referencia no tiene una del INVIMA para fusionar. Vuelva a abrir la lista.');
            }

            $invima = CatalogoMaestro::query()->where('origen', CatalogoMaestro::ORIGEN_INVIMA)->lockForUpdate()->findOrFail($local->fusion_propuesta_con);

            $deLaLocal = Producto::withTrashed()->where('catalogo_maestro_id', $local->id)->lockForUpdate()->first();
            $invimaTieneProducto = Producto::withTrashed()->where('catalogo_maestro_id', $invima->id)->exists();
            if ($deLaLocal !== null && ! $deLaLocal->trashed() && $invimaTieneProducto) {
                throw ReferenciaLocalRechazada::noSePuedeFusionar("La droguería ya tiene un producto con «{$invima->nombre_comercial}» del INVIMA, y el de la referencia local sigue en venta: un medicamento no puede quedar dos veces. Retire del catálogo el producto de la referencia local (cuando ya no tenga unidades que se puedan vender) y vuelva a fusionar.");
            }
            $mover = $deLaLocal !== null && ! $invimaTieneProducto ? $deLaLocal : null;

            if ($mover !== null && ! $invima->porClasificar()
                && $local->condicion_venta === CondicionVenta::ControlEspecial && $invima->condicion_venta !== CondicionVenta::ControlEspecial) {
                throw ReferenciaLocalRechazada::noSePuedeFusionar("El producto es de control especial y «{$invima->nombre_comercial}» del INVIMA está clasificada como {$invima->condicion_venta->etiqueta()}: no pasa a otra condición en silencio. Revise la clasificación de la del INVIMA y vuelva a fusionar.");
            }

            $clasificacion = $this->clasificar($invima, $local, $userId);

            if ($mover !== null) {
                $mover->forceFill(['catalogo_maestro_id' => $invima->id, 'version' => $mover->version + 1])->save();
                $this->bitacora->registrar('producto.maestro_cambiado', $userId, 'producto', $mover->id,
                    ['catalogo_maestro_id' => $local->id], ['catalogo_maestro_id' => $invima->id, 'por' => 'fusion_de_referencia_local']);
            }
            $codigos = CodigoBarras::query()->where('catalogo_maestro_id', $local->id)->update(['catalogo_maestro_id' => $invima->id, 'updated_at' => now()]);

            $antes = ['fusion_propuesta_con' => $local->fusion_propuesta_con, 'cum_invima' => $local->cum_invima];
            $local->forceFill(['fusionada_con' => $invima->id, 'fusion_propuesta_con' => null, 'version' => $local->version + 1])->save();

            $this->bitacora->registrar('catalogo_maestro.local_fusionada', $userId, 'catalogo_maestro', $local->id, $antes, [
                'con' => $invima->id,
                'producto_movido' => $mover?->id,
                'producto_que_queda_con_la_local' => $mover === null ? $deLaLocal?->id : null,
                'codigos_de_barras' => $codigos,
                'clasificacion_de_la_del_invima' => $clasificacion,
            ]);

            // Lo publicado que la clasificación del INVIMA no deje vender sale de la tienda (HU-04.5).
            $this->retirar->handle([$invima->id], $userId, 'Se fusionó con la referencia del INVIMA.');

            return new ResultadoFusion($invima, $mover?->id, $clasificacion);
        });
    }

    /** La clasificación de la del INVIMA al fusionar: tomada de la local, respetada o pendiente del regente. */
    private function clasificar(CatalogoMaestro $invima, CatalogoMaestro $local, int $userId): string
    {
        if (! $invima->porClasificar()) {
            return ResultadoFusion::CLASIFICACION_RESPETADA;
        }

        $enLaLista = $this->advertencia->para((string) $invima->principio_activo);
        $eraControlEspecial = $invima->condicion_venta === CondicionVenta::ControlEspecial;
        if ($local->condicion_venta !== CondicionVenta::ControlEspecial && ($enLaLista !== [] || $eraControlEspecial)) {
            return ResultadoFusion::CLASIFICACION_PENDIENTE;
        }

        $antes = $this->clasificacion($invima);
        $invima->forceFill([
            'condicion_venta' => $local->condicion_venta,
            'requiere_cadena_frio' => $local->requiere_cadena_frio,
            'precio_maximo_regulado' => $local->precio_maximo_regulado,
            'clasificado_at' => now(),
            'clasificado_por' => $userId,
            'version' => $invima->version + 1,
        ])->save();

        $this->bitacora->registrar('catalogo_maestro.clasificado', $userId, 'catalogo_maestro', $invima->id, $antes, [
            ...$this->clasificacion($invima),
            'en_lista_control_especial' => $enLaLista,
            'motivo' => "Tomada de la referencia local #{$local->id} al fusionarla.",
        ]);

        return ResultadoFusion::CLASIFICACION_TOMADA;
    }

    /** @return array<string, mixed> */
    private function clasificacion(CatalogoMaestro $maestro): array
    {
        return [
            'condicion_venta' => $maestro->condicion_venta,
            'requiere_cadena_frio' => $maestro->requiere_cadena_frio,
            'precio_maximo_regulado' => $maestro->precio_maximo_regulado,
            'clasificado' => ! $maestro->porClasificar(),
        ];
    }
}
