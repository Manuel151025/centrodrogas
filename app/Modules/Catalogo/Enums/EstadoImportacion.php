<?php

namespace App\Modules\Catalogo\Enums;

/**
 * En qué va una lista subida para importar (M05).
 *
 * borrador → analizando → analizada, o fallida si el análisis no terminó.
 * Cambiar el mapeo de una analizada la devuelve a borrador. Cancelar se puede
 * mientras no se haya importado. La importación y la reversión (HU-05.3 y
 * HU-05.4) agregan los suyos.
 */
enum EstadoImportacion: string
{
    case Borrador = 'borrador';
    case Analizando = 'analizando';
    case Analizada = 'analizada';
    case Fallida = 'fallida';
    case Cancelada = 'cancelada';

    /** Se puede volver a mapear, analizar o cancelar. */
    public function editable(): bool
    {
        return in_array($this, [self::Borrador, self::Analizada, self::Fallida], true);
    }
}
