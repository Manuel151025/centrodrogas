<?php

namespace App\Modules\Catalogo\Enums;

/**
 * Qué hacer con las filas de productos que ya existen (HU-05.2, RF05-03).
 *
 * Decisión al construirla (23-11-2026): «actualizar todo lo editable» del doc
 * 09 queda fuera, porque el panel todavía no tiene una acción para editar la
 * marca, la presentación o la categoría de un producto. De un medicamento,
 * además, todo eso lo dice el maestro (R04).
 */
enum DecisionDuplicados: string
{
    case ActualizarPrecio = 'actualizar_precio';
    case Ignorar = 'ignorar';

    public function etiqueta(): string
    {
        return match ($this) {
            self::ActualizarPrecio => 'Actualizar el precio',
            self::Ignorar => 'Dejarlos como están',
        };
    }
}
