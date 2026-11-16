<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Inventario\Consultas\LotesVendibles;
use App\Modules\Inventario\Data\EntradaDeLote;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Exceptions\EntradaRechazada;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\Proveedor;
use App\Modules\Shared\Enums\TipoMovimiento;
use Illuminate\Support\Facades\DB;

/**
 * Recepción técnica de un lote (Res. 1403 de 2007, RF04-03): crea la entrada
 * del lote y su movimiento `entrada_compra`, o no crea nada.
 *
 * No se recibe un lote que no se podría vender: le deben quedar los días de
 * vida útil que exige el motor para su tipo de producto. Tampoco de un
 * producto o un proveedor de otra droguería, ni de un proveedor que no esté
 * autorizado ese día (HU-04.3a).
 */
final class RegistrarEntrada
{
    private const COSTO = '/^\d{1,10}(\.\d{1,2})?$/';

    public function __construct(
        private readonly ConsultaCatalogo $catalogo,
        private readonly LotesVendibles $vendibles,
    ) {}

    public function handle(EntradaDeLote $entrada): Lote
    {
        $numeroLote = self::normalizarLote($entrada->numeroLote);
        $this->verificar($entrada, $numeroLote);

        return DB::transaction(function () use ($entrada, $numeroLote): Lote {
            $lote = (new Lote)->forceFill([
                'producto_id' => $entrada->productoId,
                'proveedor_id' => $entrada->proveedorId,
                'numero_lote' => $numeroLote,
                'fecha_vencimiento' => $entrada->fechaVencimiento->format('Y-m-d'),
                'cantidad_inicial' => $entrada->cantidad,
                'cantidad_actual' => $entrada->cantidad,
                'costo_unitario' => $entrada->costoUnitario,
                'fecha_ingreso' => Lote::dia($entrada->hoy),
                'estado' => EstadoLote::Disponible,
            ]);
            $lote->save();

            (new MovimientoInventario)->forceFill([
                'producto_id' => $entrada->productoId,
                'lote_id' => $lote->id,
                'tipo' => TipoMovimiento::EntradaCompra,
                'cantidad' => $entrada->cantidad,
                'saldo_anterior' => 0,
                'saldo_nuevo' => $entrada->cantidad,
                'documento_tipo' => 'factura_proveedor',
                'documento_id' => trim($entrada->numeroFactura),
                'user_id' => $entrada->recibidoPor,
            ])->save();

            return $lote;
        });
    }

    /** El número de lote se compara sin espacios sobrantes y sin distinguir mayúsculas. */
    private static function normalizarLote(string $numero): string
    {
        return mb_strtoupper(trim($numero));
    }

    private function verificar(EntradaDeLote $entrada, string $numeroLote): void
    {
        if ($entrada->cantidad <= 0) {
            throw EntradaRechazada::cantidad($entrada->cantidad);
        }

        if ($numeroLote === '') {
            throw EntradaRechazada::sinDato('el número de lote');
        }

        if (trim($entrada->numeroFactura) === '') {
            throw EntradaRechazada::sinDato('el número de la factura del proveedor');
        }

        if (preg_match(self::COSTO, $entrada->costoUnitario) !== 1) {
            throw EntradaRechazada::costo($entrada->costoUnitario);
        }

        $producto = $this->catalogo->producto($entrada->productoId)
            ?? throw EntradaRechazada::productoAjeno($entrada->productoId);

        // Lo que no se podría vender no se recibe: la misma frontera que la venta.
        if (! $this->vendibles->alcanza($producto->esMedicamento, $entrada->fechaVencimiento, $entrada->hoy)) {
            $minimo = $this->vendibles->vencimientoMinimo($producto->esMedicamento, $entrada->hoy);

            throw EntradaRechazada::vidaUtilInsuficiente($numeroLote, $entrada->fechaVencimiento->format('Y-m-d'), $minimo);
        }

        if (! Proveedor::query()->whereKey($entrada->proveedorId)->exists()) {
            throw EntradaRechazada::proveedorAjeno($entrada->proveedorId);
        }

        // Res. 1403 de 2007: solo de un proveedor que el regente verificó (HU-04.3a).
        if (! Proveedor::query()->autorizadosEn($entrada->hoy)->whereKey($entrada->proveedorId)->exists()) {
            throw EntradaRechazada::proveedorNoAutorizado();
        }
    }
}
