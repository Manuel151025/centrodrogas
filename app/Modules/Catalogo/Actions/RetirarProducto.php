<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Exceptions\RetiroRechazado;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Inventario\Contracts\ConsultaInventario;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Retira un producto que ya no se vende (HU-04.9; doc 03 §6.5 pendiente 17).
 *
 * - Lo retira el administrador (`productos.editar`).
 * - No se retira mientras tenga unidades que se puedan vender (decisión del
 *   propietario): primero se venden o se ajustan. Tampoco con unidades en
 *   lotes bloqueados: una vez retirado, nada las alcanzaría (lo encontró la
 *   revisión). Lo vencido o fuera de la venta por vida útil no lo impide: va
 *   a la baja.
 * - Es un borrado lógico: sale de la tienda, del panel y del mostrador, y su
 *   historia (movimientos, actas, bitácora) queda intacta. Sus lotes salen de
 *   la venta (`LotesVendibles` solo cuenta productos vigentes) y lo que les
 *   quede aparece en «fuera de la venta» para la baja, sea cual sea su fecha:
 *   también si una recepción le sumó unidades en el mismo instante.
 * - Se despublica al retirarlo. Un medicamento se puede volver a activar
 *   desde el maestro (HU-04.1, `producto.reactivado`): vuelve sin publicar.
 * - Bloqueo optimista con `version`. Deja `producto.retirado` en la bitácora.
 */
final class RetirarProducto
{
    public function __construct(
        private readonly ConsultaInventario $inventario,
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(int $productoId, int $versionVista, int $userId, DateTimeImmutable $hoy): void
    {
        $this->firmante->exigir($userId, 'Solo el administrador retira productos del catálogo.', 'productos.editar');

        DB::transaction(function () use ($productoId, $versionVista, $userId, $hoy): void {
            $producto = Producto::query()->lockForUpdate()->findOrFail($productoId);
            if ($producto->version !== $versionVista) {
                throw RetiroRechazado::desactualizado();
            }

            $vendibles = $this->inventario->disponibles([$producto->id], $hoy)[$producto->id] ?? 0;
            if ($vendibles > 0) {
                throw RetiroRechazado::tieneUnidades($vendibles);
            }
            $bloqueadas = $this->inventario->bloqueadas([$producto->id])[$producto->id] ?? 0;
            if ($bloqueadas > 0) {
                throw RetiroRechazado::tieneBloqueadas($bloqueadas);
            }

            $antes = ['publicado' => $producto->publicado, 'destacable' => $producto->destacable];
            $producto->publicado = false;
            $producto->destacable = false;
            $producto->version++;
            $producto->save();
            $producto->delete();

            $this->bitacora->registrar('producto.retirado', $userId, 'producto', $producto->id, $antes, ['retirado' => true]);
        });
    }
}
