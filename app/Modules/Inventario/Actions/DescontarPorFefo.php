<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Inventario\Consultas\LotesVendibles;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Exceptions\StockInsuficiente;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Shared\Enums\TipoMovimiento;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Descuenta un documento de venta completo (un ticket del mostrador, un pedido
 * web) por FEFO (R12, RF04-04, doc 03 §8.1): por cada producto, primero el
 * lote que vence primero, abarcando varios si hace falta. Todo o nada: si a
 * una sola línea no le alcanzan las unidades vendibles, no se descuenta nada.
 *
 * Bloqueo pesimista, en dos pasos y por clave primaria:
 * 1. Los ids candidatos de todos los productos del documento, sin bloquear.
 * 2. Esas filas se bloquean con FORCE INDEX (PRIMARY): el recorrido va en
 *    orden de id, así que dos documentos bloquean siempre en el mismo orden,
 *    sea cual sea el orden de sus líneas, y solo hay record locks. La
 *    condición de vendible se vuelve a evaluar ahí, sobre la última versión.
 *
 * Sin FORCE INDEX, el global scope de la droguería lleva a MySQL a recorrer el
 * índice FEFO con gap locks, y al marcar un lote `agotado` la caja que ganó
 * choca con las que esperan: deadlock (doc 03 §8.1, lo encontró la revisión).
 *
 * Idempotente por documento (regla 10): si el documento ya se descontó,
 * devuelve lo que se descontó entonces en vez de descontar otra vez. La base
 * lo respalda con una clave única por documento y lote.
 */
final class DescontarPorFefo
{
    private const INTENTOS_ANTE_DEADLOCK = 3;

    public function __construct(private readonly LotesVendibles $vendibles) {}

    /**
     * @param  array<int, int>  $lineas  [producto_id => unidades]
     * @return array<int, array<int, int>> [producto_id => [lote_id => unidades]]
     *
     * @throws StockInsuficiente
     */
    public function handle(array $lineas, DateTimeImmutable $hoy, int $userId, string $documentoTipo, string $documentoId): array
    {
        $this->verificar($lineas, $documentoTipo, $documentoId);
        ksort($lineas);

        return DB::transaction(function () use ($lineas, $hoy, $userId, $documentoTipo, $documentoId): array {
            $yaDescontado = $this->yaDescontado($documentoTipo, $documentoId);
            if ($yaDescontado !== []) {
                return $yaDescontado;
            }

            // "Vendible" se define una sola vez (LotesVendibles) y se exige dos:
            // al elegir candidatos y otra vez con el bloqueo puesto.
            $vendibles = $this->vendibles->de(array_keys($lineas), $hoy);
            $candidatos = (clone $vendibles)->pluck('id');

            $lotesPorProducto = (clone $vendibles)
                ->forceIndex('PRIMARY')
                ->whereKey($candidatos)
                ->enOrdenFefo()
                ->lockForUpdate()
                ->get()
                ->groupBy('producto_id');

            foreach ($lineas as $productoId => $cantidad) {
                $vendibles = (int) ($lotesPorProducto[$productoId] ?? new Collection)->sum('cantidad_actual');

                if ($vendibles < $cantidad) {
                    // «Hay pero vencidas o por vencer» no es «no hay» (HU-04.7, criterio 5).
                    throw StockInsuficiente::para($productoId, $cantidad, $vendibles, $this->vendibles->unidadesFueraDeVenta($productoId, $hoy));
                }
            }

            $descontado = [];
            foreach ($lineas as $productoId => $cantidad) {
                $documento = [$userId, $documentoTipo, $documentoId];
                $descontado[$productoId] = $this->descontarProducto($lotesPorProducto[$productoId], $cantidad, $documento);
            }

            return $descontado;
        }, self::INTENTOS_ANTE_DEADLOCK);
    }

    /** @param  array<int, int>  $lineas */
    private function verificar(array $lineas, string $documentoTipo, string $documentoId): void
    {
        if ($lineas === []) {
            throw new InvalidArgumentException('Un documento de venta sin líneas no descuenta nada.');
        }

        if (trim($documentoTipo) === '' || trim($documentoId) === '') {
            throw new InvalidArgumentException('Toda salida de inventario necesita el documento que la causó.');
        }

        foreach ($lineas as $productoId => $cantidad) {
            if ($cantidad <= 0) {
                throw new InvalidArgumentException("La cantidad a descontar del producto #{$productoId} tiene que ser mayor que cero; llegó {$cantidad}.");
            }
        }
    }

    /** @return array<int, array<int, int>> lo que ya se descontó con este documento, o [] */
    private function yaDescontado(string $documentoTipo, string $documentoId): array
    {
        return MovimientoInventario::query()
            ->where('tipo', TipoMovimiento::SalidaVenta)
            ->where('documento_tipo', $documentoTipo)
            ->where('documento_id', $documentoId)
            ->orderBy('id')
            ->get()
            ->groupBy('producto_id')
            ->map(fn (Collection $salidas): array => $salidas->pluck('cantidad', 'lote_id')->all())
            ->all();
    }

    /**
     * @param  Collection<int, Lote>  $lotes  ya bloqueados y en orden FEFO
     * @param  array{int, string, string}  $documento  [user_id, tipo, id]
     * @return array<int, int> [lote_id => unidades]
     */
    private function descontarProducto(Collection $lotes, int $cantidad, array $documento): array
    {
        [$userId, $documentoTipo, $documentoId] = $documento;
        $porLote = [];
        $faltan = $cantidad;

        foreach ($lotes as $lote) {
            if ($faltan === 0) {
                break;
            }

            $toma = min($faltan, $lote->cantidad_actual);
            $anterior = $lote->cantidad_actual;

            $lote->cantidad_actual = $anterior - $toma;
            $lote->version++;
            if ($lote->cantidad_actual === 0) {
                $lote->estado = EstadoLote::Agotado;
            }
            $lote->save();

            (new MovimientoInventario)->forceFill([
                'producto_id' => $lote->producto_id,
                'lote_id' => $lote->id,
                'tipo' => TipoMovimiento::SalidaVenta,
                'cantidad' => $toma,
                'saldo_anterior' => $anterior,
                'saldo_nuevo' => $lote->cantidad_actual,
                'documento_tipo' => $documentoTipo,
                'documento_id' => $documentoId,
                'user_id' => $userId,
            ])->save();

            $porLote[$lote->id] = $toma;
            $faltan -= $toma;
        }

        return $porLote;
    }
}
