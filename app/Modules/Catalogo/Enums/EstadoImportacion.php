<?php

namespace App\Modules\Catalogo\Enums;

/**
 * En qué va una lista subida para importar (M05).
 *
 * borrador → analizando → analizada, o fallida si el análisis no terminó.
 * Cambiar el mapeo de una analizada la devuelve a borrador. Cancelar se puede
 * mientras no se haya importado. Confirmarla (HU-05.3): importando →
 * importada. La reversión (HU-05.4) agrega el suyo.
 */
enum EstadoImportacion: string
{
    case Borrador = 'borrador';
    case Analizando = 'analizando';
    case Analizada = 'analizada';
    case Fallida = 'fallida';
    case Cancelada = 'cancelada';
    case Importando = 'importando';
    case Importada = 'importada';

    /** Para la lista de listas recientes. */
    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Sin analizar',
            self::Analizando => 'Analizándose',
            self::Analizada => 'Analizada, falta importarla',
            self::Fallida => 'El análisis no terminó',
            self::Cancelada => 'Cancelada',
            self::Importando => 'Importándose',
            self::Importada => 'Importada',
        };
    }

    /** Se puede volver a mapear, analizar o cancelar. */
    public function editable(): bool
    {
        return in_array($this, [self::Borrador, self::Analizada, self::Fallida], true);
    }
}
