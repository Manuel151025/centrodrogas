<?php

namespace App\Modules\Catalogo\Enums;

/**
 * Lo que pasó con una fila al importar la lista (HU-05.3).
 */
enum ResultadoDeFila: string
{
    /** Se hizo lo que decía el análisis. */
    case Hecho = 'hecho';

    /** No había nada que hacer, o se decidió dejar el producto como estaba. */
    case Ignorada = 'ignorada';

    /** No se pudo: el motivo va en el mensaje. */
    case Fallo = 'fallo';

    /** Estaba para revisar y nadie la resolvió: no se importó. */
    case SinResolver = 'sin_resolver';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Hecho => 'Importada',
            self::Ignorada => 'Sin cambios',
            self::Fallo => 'No se pudo importar',
            self::SinResolver => 'Sin resolver: no se importó',
        };
    }
}
