<?php

namespace App\Modules\Catalogo\Contracts;

/**
 * Lo que se sabe de un código de barras leído (HU-03.4).
 *
 * - Producto: es de un producto activo de la droguería.
 * - NoDisponible: es de un medicamento que la droguería no ha activado, o de
 *   un producto retirado; la descripción dice cuál y qué hacer.
 * - Desconocido: nadie lo ha asociado todavía.
 * - Invalido: no es un código de producto o se leyó mal.
 */
enum EstadoDeCodigo: string
{
    case Producto = 'producto';
    case NoDisponible = 'no_disponible';
    case Desconocido = 'desconocido';
    case Invalido = 'invalido';
}
