<?php

declare(strict_types=1);

namespace App\Modules\Dispensacion\Contracts;

/**
 * Dónde se le puede mostrar un producto (R03). Todo lo que no es búsqueda es
 * mostrarle algo a quien no lo pidió.
 *
 * `Busqueda` es solo el resultado de un término escrito por el usuario: una
 * búsqueda vacía con filtros es un listado navegable y se pregunta como
 * `CategoriaNavegable`.
 */
enum Vitrina: string
{
    case Portada = 'portada';
    case CategoriaNavegable = 'categoria_navegable';
    case Destacados = 'destacados';
    case Promociones = 'promociones';
    case Recomendados = 'recomendados';
    case Equivalentes = 'equivalentes';
    case Busqueda = 'busqueda';
}
