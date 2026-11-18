<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Inventario\Exceptions\MinimoRechazado;
use App\Modules\Inventario\Models\Existencia;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Fija o quita el stock mínimo de un producto (HU-04.8, RF04-09).
 *
 * - Lo fijan el administrador y el regente (`inventario.ajustar`, decisión
 *   del propietario).
 * - `null` lo quita: el producto deja de alertar. Una fila con mínimo nulo es
 *   lo mismo que no tener fila.
 * - Bloqueo optimista (regla 9): `versionVista` es la versión que mostraba la
 *   pantalla (0 si el producto todavía no tenía fila). Si otra persona lo
 *   cambió entretanto, se rechaza.
 * - La fila se crea primero (`insertOrIgnore`, vacía) y después se bloquea:
 *   así el bloqueo cae sobre una fila que existe. Un SELECT … FOR UPDATE
 *   sobre una fila que todavía no existe toma un bloqueo de hueco, y dos
 *   personas fijando el primer mínimo a la vez —aun de productos distintos—
 *   chocan en un deadlock (doc 03, HU-04.1; lo encontró la revisión).
 * - Deja una fila en la bitácora con el mínimo de antes y el de después; sin
 *   cambio no escribe nada.
 */
final class FijarStockMinimo
{
    public const MAXIMO = 100_000;

    private const INTENTOS_ANTE_DEADLOCK = 3;

    public function __construct(
        private readonly ConsultaCatalogo $catalogo,
        private readonly DrogueriaActual $drogueria,
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(int $productoId, ?int $minimo, int $versionVista, int $userId): Existencia
    {
        $this->firmante->exigir($userId, 'Solo el regente o el administrador fijan el stock mínimo.', 'inventario.ajustar');

        if ($minimo !== null && ($minimo < 1 || $minimo > self::MAXIMO)) {
            throw MinimoRechazado::valor();
        }
        if ($this->catalogo->producto($productoId) === null) {
            throw (new ModelNotFoundException)->setModel(Existencia::class, [$productoId]);
        }

        return DB::transaction(function () use ($productoId, $minimo, $versionVista, $userId): Existencia {
            Existencia::query()->insertOrIgnore([
                'drogueria_id' => $this->drogueria->id(),
                'producto_id' => $productoId,
                'stock_minimo' => null,
                'version' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $existencia = Existencia::query()->where('producto_id', $productoId)->lockForUpdate()->firstOrFail();
            if ($existencia->version !== $versionVista) {
                throw MinimoRechazado::otraPersona();
            }

            $antes = $existencia->stock_minimo;
            if ($antes === $minimo) {
                return $existencia;
            }

            $existencia->stock_minimo = $minimo;
            $existencia->version++;
            $existencia->save();

            $this->bitacora->registrar('existencia.minimo_cambiado', $userId, 'producto', $productoId,
                ['stock_minimo' => $antes],
                ['stock_minimo' => $minimo],
            );

            return $existencia;
        }, self::INTENTOS_ANTE_DEADLOCK);
    }
}
