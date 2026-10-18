<?php

declare(strict_types=1);

namespace App\Modules\Shared\Enums;

/**
 * Condición de venta de un medicamento según el registro sanitario INVIMA.
 *
 * Es el dato que gobierna las reglas R01, R02 y R03. Los métodos de abajo
 * solo clasifican la condición; el veredicto lo emite siempre
 * MotorReglasDispensacion, no quien pregunta.
 */
enum CondicionVenta: string
{
    case VentaLibre = 'venta_libre';
    case BajoFormula = 'bajo_formula';
    case ControlEspecial = 'control_especial';

    public function etiqueta(): string
    {
        return match ($this) {
            self::VentaLibre => 'Venta libre',
            self::BajoFormula => 'Bajo fórmula médica',
            self::ControlEspecial => 'Control especial',
        };
    }

    /** Se dispensa solo con prescripción médica. */
    public function requiereFormula(): bool
    {
        return $this !== self::VentaLibre;
    }

    /** Medicamento de control especial (Res. 1478/2006). */
    public function esControlEspecial(): bool
    {
        return $this === self::ControlEspecial;
    }
}
