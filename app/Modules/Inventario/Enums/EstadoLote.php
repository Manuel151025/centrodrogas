<?php

namespace App\Modules\Inventario\Enums;

/**
 * Estado de un lote (doc 03 §6.5).
 *
 * El estado no basta para saber si un lote se puede vender: uno `disponible`
 * cuya fecha ya pasó sigue sin venderse. Lo vendible lo decide
 * Lote::scopeVendiblesEn() con la fecha, no este enum.
 */
enum EstadoLote: string
{
    case Disponible = 'disponible';
    case Agotado = 'agotado';
    case Vencido = 'vencido';
    case Bloqueado = 'bloqueado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Disponible => 'Disponible',
            self::Agotado => 'Agotado',
            self::Vencido => 'Vencido',
            self::Bloqueado => 'Bloqueado',
        };
    }
}
