<?php

namespace App\Modules\Catalogo\Enums;

/**
 * En qué va una lista subida para importar (M05). Hoy, solo lo de HU-05.1:
 * el borrador que se está mapeando y el que se canceló. La cola, el resultado
 * y la reversión agregan los suyos (HU-05.3 y HU-05.4).
 */
enum EstadoImportacion: string
{
    case Borrador = 'borrador';
    case Cancelada = 'cancelada';
}
