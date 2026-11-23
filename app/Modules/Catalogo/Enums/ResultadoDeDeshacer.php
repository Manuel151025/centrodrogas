<?php

namespace App\Modules\Catalogo\Enums;

/**
 * Lo que pasó con una fila al deshacer la importación (HU-05.4).
 */
enum ResultadoDeDeshacer: string
{
    /** Se deshizo lo que la importación hizo con la fila. */
    case Deshecha = 'deshecha';

    /** No se tocó: el motivo va en el mensaje (tiene inventario, cambió después…). */
    case NoSePudo = 'no_se_pudo';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Deshecha => 'Deshecha',
            self::NoSePudo => 'No se pudo deshacer',
        };
    }
}
