<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Exceptions\BloqueoSinMotivo;
use App\Modules\Inventario\Exceptions\LoteNoEncontrado;
use App\Modules\Inventario\Models\Lote;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Retira de la venta un lote por número (alerta sanitaria del INVIMA, avería,
 * cuarentena): todas sus entradas, de cualquier factura (ADR-12). Desde el
 * commit, el FEFO no lo toca ni la tienda lo cuenta como disponible.
 *
 * Bloquea igual que DescontarPorFefo, por clave primaria y en orden de id,
 * para no cruzarse en deadlock con una venta del mismo producto; si InnoDB
 * declara uno de todos modos, reintenta.
 *
 * No mueve unidades, así que no deja movimiento de inventario: lo que queda es
 * quién, cuándo y por qué en el propio lote, y se conserva el primer motivo.
 * Una bitácora inmutable de cada alerta llega con la tabla `auditoria`.
 */
final class BloquearLote
{
    private const INTENTOS_ANTE_DEADLOCK = 3;

    /** @return int cuántas entradas del lote quedaron bloqueadas */
    public function handle(int $productoId, string $numeroLote, string $motivo, int $userId, DateTimeImmutable $ahora): int
    {
        if (trim($motivo) === '') {
            throw BloqueoSinMotivo::crear();
        }

        $numero = mb_strtoupper(trim($numeroLote));

        return DB::transaction(function () use ($productoId, $numero, $motivo, $userId, $ahora): int {
            $ids = Lote::query()->where('producto_id', $productoId)->where('numero_lote', $numero)->pluck('id');

            $entradas = Lote::query()->forceIndex('PRIMARY')->whereKey($ids)->lockForUpdate()->get();

            if ($entradas->isEmpty()) {
                throw LoteNoEncontrado::numero($productoId, $numero);
            }

            $porBloquear = $entradas->reject(fn (Lote $lote): bool => $lote->estado === EstadoLote::Bloqueado);

            foreach ($porBloquear as $lote) {
                $lote->forceFill([
                    'estado' => EstadoLote::Bloqueado,
                    'motivo_bloqueo' => trim($motivo),
                    'bloqueado_at' => $ahora,
                    'bloqueado_por' => $userId,
                    'version' => $lote->version + 1,
                ])->save();
            }

            return $porBloquear->count();
        }, self::INTENTOS_ANTE_DEADLOCK);
    }
}
