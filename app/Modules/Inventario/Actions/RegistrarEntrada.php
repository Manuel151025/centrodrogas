<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Inventario\Consultas\LotesVendibles;
use App\Modules\Inventario\Data\EntradaDeLote;
use App\Modules\Inventario\Data\ReglasDeEntrada;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Enums\OrigenLote;
use App\Modules\Inventario\Exceptions\EntradaRechazada;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\Proveedor;
use App\Modules\Shared\Enums\TipoMovimiento;
use Illuminate\Support\Facades\DB;

/**
 * El único camino que crea lotes (ADR-15, ADR-16): el lote y su movimiento de
 * entrada, o nada. Lo llaman la recepción técnica y el inventario inicial, y
 * nadie más (lo verifica una prueba de arquitectura).
 *
 * - **Por compra** (`entrada_compra`, Res. 1403 de 2007, RF04-03): de un
 *   proveedor de la droguería autorizado ese día (HU-04.3a), con su factura y
 *   su costo. No se recibe un lote que no se podría vender: le deben quedar
 *   los días de vida útil que exige el motor para su tipo de producto.
 * - **Por inventario inicial** (`inventario_inicial`, HU-05.7): lo que ya
 *   está en los estantes, sin proveedor, con el acta como documento y el
 *   costo si se sabe. Entra aunque esté vencido o sin vida útil: así queda
 *   para la baja (HU-04.7), y no se vende, porque eso lo decide la fecha
 *   (LotesVendibles), no esta clase.
 *
 * Nunca de un producto de otra droguería.
 */
final class RegistrarEntrada
{
    public function __construct(
        private readonly ConsultaCatalogo $catalogo,
        private readonly LotesVendibles $vendibles,
    ) {}

    public function handle(EntradaDeLote $entrada): Lote
    {
        $numeroLote = ReglasDeEntrada::numeroLote($entrada->numeroLote);
        $this->verificar($entrada, $numeroLote);

        return DB::transaction(function () use ($entrada, $numeroLote): Lote {
            $lote = (new Lote)->forceFill([
                'producto_id' => $entrada->productoId,
                'proveedor_id' => $entrada->proveedorId,
                'origen' => $entrada->tipo === TipoMovimiento::InventarioInicial ? OrigenLote::InventarioInicial : OrigenLote::Compra,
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
                'tipo' => $entrada->tipo,
                'cantidad' => $entrada->cantidad,
                'saldo_anterior' => 0,
                'saldo_nuevo' => $entrada->cantidad,
                'documento_tipo' => $entrada->tipo === TipoMovimiento::InventarioInicial ? 'inventario_inicial' : 'factura_proveedor',
                'documento_id' => trim($entrada->documento),
                'user_id' => $entrada->recibidoPor,
            ])->save();

            return $lote;
        });
    }

    private function verificar(EntradaDeLote $entrada, string $numeroLote): void
    {
        if ($entrada->cantidad <= 0) {
            throw EntradaRechazada::cantidad($entrada->cantidad);
        }

        if ($numeroLote === '') {
            throw EntradaRechazada::sinDato('el número de lote');
        }

        $compra = match ($entrada->tipo) {
            TipoMovimiento::EntradaCompra => true,
            TipoMovimiento::InventarioInicial => false,
            default => throw EntradaRechazada::tipoNoEsEntrada($entrada->tipo->value),
        };

        if (trim($entrada->documento) === '') {
            throw EntradaRechazada::sinDato($compra ? 'el número de la factura del proveedor' : 'el acta del inventario inicial');
        }

        // El costo de una compra es obligatorio; el del inventario inicial, si se sabe.
        if (($compra || $entrada->costoUnitario !== null) && preg_match(ReglasDeEntrada::COSTO, (string) $entrada->costoUnitario) !== 1) {
            throw EntradaRechazada::costo((string) $entrada->costoUnitario);
        }

        $producto = $this->catalogo->producto($entrada->productoId)
            ?? throw EntradaRechazada::productoAjeno($entrada->productoId);
        // Lo que no tiene lotes por el sistema, por ningún camino (el mismo que preguntan las actas).
        if (($porQueNo = ReglasDeEntrada::porQueNo($producto)) !== null) {
            throw EntradaRechazada::noAdmitido($porQueNo);
        }

        if (! $compra) {
            // Lo que ya estaba en los estantes no viene de un proveedor (ADR-16).
            if ($entrada->proveedorId !== null) {
                throw EntradaRechazada::inicialConProveedor();
            }

            return;
        }

        // Lo que no se podría vender no se recibe: la misma frontera que la venta.
        if (! $this->vendibles->alcanza($producto->esMedicamento, $entrada->fechaVencimiento, $entrada->hoy)) {
            $minimo = $this->vendibles->vencimientoMinimo($producto->esMedicamento, $entrada->hoy);

            throw EntradaRechazada::vidaUtilInsuficiente($numeroLote, $entrada->fechaVencimiento->format('Y-m-d'), $minimo);
        }

        if ($entrada->proveedorId === null || ! Proveedor::query()->whereKey($entrada->proveedorId)->exists()) {
            throw EntradaRechazada::proveedorAjeno((int) $entrada->proveedorId);
        }

        // Res. 1403 de 2007: solo de un proveedor que el regente verificó (HU-04.3a).
        if (! Proveedor::query()->autorizadosEn($entrada->hoy)->whereKey($entrada->proveedorId)->exists()) {
            throw EntradaRechazada::proveedorNoAutorizado();
        }
    }
}
