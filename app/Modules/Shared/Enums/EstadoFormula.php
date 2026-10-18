<?php

declare(strict_types=1);

namespace App\Modules\Shared\Enums;

/**
 * Ciclo de vida de una fórmula médica cargada por el cliente (doc 03 §6.6).
 *
 * `purgada` es el estado que deja la purga automática de la Ley 1581 de 2012:
 * la traza de auditoría se conserva, los datos clínicos ya no.
 */
enum EstadoFormula: string
{
    case Cargada = 'cargada';
    case Procesando = 'procesando';
    case Extraida = 'extraida';
    case EnValidacion = 'en_validacion';
    case Validada = 'validada';
    case Rechazada = 'rechazada';
    case Vencida = 'vencida';
    case Purgada = 'purgada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Cargada => 'Cargada',
            self::Procesando => 'Procesando',
            self::Extraida => 'Datos extraídos',
            self::EnValidacion => 'En validación',
            self::Validada => 'Validada',
            self::Rechazada => 'Rechazada',
            self::Vencida => 'Vencida',
            self::Purgada => 'Purgada',
        };
    }
}
