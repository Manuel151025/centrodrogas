<?php

namespace App\Modules\Catalogo\Enums;

/**
 * En qué va una lista subida para importar (M05).
 *
 * borrador → analizando → analizada, o fallida si el análisis no terminó.
 * Cambiar el mapeo de una analizada la devuelve a borrador. Cancelar se puede
 * mientras no se haya importado. Confirmarla (HU-05.3): importando →
 * importada. Deshacerla en las 24 horas siguientes (HU-05.4): deshaciendo →
 * deshecha.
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
    case Deshaciendo = 'deshaciendo';
    case Deshecha = 'deshecha';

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
            self::Deshaciendo => 'Deshaciéndose',
            self::Deshecha => 'Deshecha',
        };
    }

    /**
     * Se está importando, se importó, se está deshaciendo o se deshizo: la
     * pantalla solo muestra el resultado, el archivo ya no hace falta y no
     * se cancela ni lo limpia la tarea diaria.
     */
    public function conResultado(): bool
    {
        return in_array($this, [self::Importando, self::Importada, self::Deshaciendo, self::Deshecha], true);
    }

    /** Se puede volver a mapear, analizar o cancelar. */
    public function editable(): bool
    {
        return in_array($this, [self::Borrador, self::Analizada, self::Fallida], true);
    }
}
