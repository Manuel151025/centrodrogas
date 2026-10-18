<?php

declare(strict_types=1);

namespace App\Modules\Shared\Enums;

/**
 * Calidad del emparejamiento entre un ítem leído de una fórmula y un producto
 * del catálogo (doc 03 §6.6, tabla `formula_items`).
 *
 * Ningún estado de este enum autoriza nada por sí solo: ningún ítem extraído
 * por OCR llega al cliente sin aprobación de personal sanitario (ADR-05).
 */
enum EstadoMatch: string
{
    case Exacto = 'exacto';
    case Probable = 'probable';
    case SinMatch = 'sin_match';
    case Manual = 'manual';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Exacto => 'Coincidencia exacta',
            self::Probable => 'Coincidencia probable',
            self::SinMatch => 'Sin coincidencia',
            self::Manual => 'Asignado manualmente',
        };
    }
}
