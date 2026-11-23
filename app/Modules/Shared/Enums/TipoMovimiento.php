<?php

declare(strict_types=1);

namespace App\Modules\Shared\Enums;

/**
 * Tipos de movimiento de inventario (doc 03 §6.5).
 *
 * `movimientos_inventario` es una tabla inmutable: nada se corrige editando,
 * todo se corrige con un movimiento nuevo.
 */
enum TipoMovimiento: string
{
    case EntradaCompra = 'entrada_compra';
    case SalidaVenta = 'salida_venta';
    case AjustePositivo = 'ajuste_positivo';
    case AjusteNegativo = 'ajuste_negativo';
    case BajaVencimiento = 'baja_vencimiento';
    case DevolucionProveedor = 'devolucion_proveedor';
    case DevolucionCliente = 'devolucion_cliente';
    case BajaDevolucion = 'baja_devolucion';
    case InventarioInicial = 'inventario_inicial';

    public function etiqueta(): string
    {
        return match ($this) {
            self::EntradaCompra => 'Entrada por compra',
            self::SalidaVenta => 'Salida por venta',
            self::AjustePositivo => 'Ajuste positivo',
            self::AjusteNegativo => 'Ajuste negativo',
            self::BajaVencimiento => 'Baja por vencimiento',
            self::DevolucionProveedor => 'Devolución a proveedor',
            self::DevolucionCliente => 'Devolución de cliente',
            self::BajaDevolucion => 'Baja por devolución',
            self::InventarioInicial => 'Inventario inicial',
        };
    }

    /**
     * Cómo afecta el saldo del lote: +1 suma unidades, -1 las resta.
     *
     * Un medicamento que salió del establecimiento no vuelve a la venta
     * (doc 03 §7). Por eso la devolución de un cliente son dos movimientos:
     * `devolucion_cliente` (+1) sobre un lote bloqueado, que registra que la
     * unidad volvió físicamente, y `baja_devolucion` (-1), que la retira.
     */
    public function signo(): int
    {
        return match ($this) {
            self::EntradaCompra,
            self::AjustePositivo,
            self::DevolucionCliente,
            self::InventarioInicial => 1,

            self::SalidaVenta,
            self::AjusteNegativo,
            self::BajaVencimiento,
            self::DevolucionProveedor,
            self::BajaDevolucion => -1,
        };
    }
}
