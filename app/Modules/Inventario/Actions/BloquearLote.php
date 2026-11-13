<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Exceptions\BloqueoSinMotivo;
use App\Modules\Inventario\Exceptions\LoteNoEncontrado;
use App\Modules\Inventario\Models\Lote;
use App\Support\Auditoria\Bitacora;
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
 * No mueve unidades, así que no deja movimiento de inventario. El lote guarda
 * el primer motivo; la bitácora `auditoria` guarda cada alerta, también la
 * segunda sobre un lote que ya estaba bloqueado (HU-00, doc 03 §6.5 #10).
 */
final class BloquearLote
{
    private const INTENTOS_ANTE_DEADLOCK = 3;

    public function __construct(private readonly Bitacora $bitacora) {}

    /** @return int cuántas entradas del lote quedaron bloqueadas */
    public function handle(int $productoId, string $numeroLote, string $motivo, int $userId, DateTimeImmutable $ahora): int
    {
        if (trim($motivo) === '') {
            throw BloqueoSinMotivo::crear();
        }

        $numero = mb_strtoupper(trim($numeroLote));
        $motivo = trim($motivo);

        return DB::transaction(function () use ($productoId, $numero, $motivo, $userId, $ahora): int {
            $ids = Lote::query()->where('producto_id', $productoId)->where('numero_lote', $numero)->pluck('id');

            $entradas = Lote::query()->forceIndex('PRIMARY')->whereKey($ids)->lockForUpdate()->get();

            if ($entradas->isEmpty()) {
                throw LoteNoEncontrado::numero($productoId, $numero);
            }

            $bloqueadas = 0;

            foreach ($entradas as $lote) {
                if ($lote->estado === EstadoLote::Bloqueado) {
                    $this->bitacora->registrar('lote.alerta_adicional', $userId, 'lote', $lote->id, despues: ['motivo' => $motivo]);

                    continue;
                }

                $antes = ['estado' => $lote->estado];

                $lote->forceFill([
                    'estado' => EstadoLote::Bloqueado,
                    'motivo_bloqueo' => $motivo,
                    'bloqueado_at' => $ahora,
                    'bloqueado_por' => $userId,
                    'version' => $lote->version + 1,
                ])->save();

                $this->bitacora->registrar('lote.bloqueado', $userId, 'lote', $lote->id, $antes, ['estado' => EstadoLote::Bloqueado, 'motivo' => $motivo]);
                $bloqueadas++;
            }

            return $bloqueadas;
        }, self::INTENTOS_ANTE_DEADLOCK);
    }
}
