<?php

namespace App\Modules\Inventario\Enums;

/**
 * Por dónde entró un lote (ADR-16): por compra, con la recepción técnica, o
 * por el inventario inicial. La base exige que uno de compra tenga proveedor
 * y costo, y que uno inicial no tenga proveedor.
 */
enum OrigenLote: string
{
    case Compra = 'compra';
    case InventarioInicial = 'inventario_inicial';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Compra => 'Compra',
            self::InventarioInicial => 'Inventario inicial',
        };
    }
}
