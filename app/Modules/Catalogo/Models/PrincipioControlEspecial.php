<?php

namespace App\Modules\Catalogo\Models;

use App\Modules\Catalogo\Consultas\TextoDeBusqueda;
use Illuminate\Database\Eloquent\Model;

/**
 * Un principio activo de la lista de control especial que mantiene el regente
 * (HU-03.2). Compartido por todas las droguerías: es la lista nacional.
 */
class PrincipioControlEspecial extends Model
{
    protected $table = 'principios_control_especial';

    /** Como escribe el INVIMA sus principios activos (TextoDeBusqueda). */
    public static function normalizar(string $texto): string
    {
        return TextoDeBusqueda::normalizar($texto);
    }
}
