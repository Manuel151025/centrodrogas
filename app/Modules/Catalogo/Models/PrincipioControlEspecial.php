<?php

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un principio activo de la lista de control especial que mantiene el regente
 * (HU-03.2). Compartido por todas las droguerías: es la lista nacional.
 */
class PrincipioControlEspecial extends Model
{
    protected $table = 'principios_control_especial';

    /**
     * Mayúsculas, sin tildes y con un solo espacio normal: como escribe el
     * INVIMA sus principios activos. Aguanta el texto pegado de un PDF: tildes
     * descompuestas (letra + marca combinable) y espacios duros.
     */
    public static function normalizar(string $texto): string
    {
        $texto = mb_scrub($texto, 'UTF-8');
        $texto = strtr(mb_strtoupper($texto, 'UTF-8'), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
        $texto = (string) preg_replace('/\p{Mn}+/u', '', $texto);
        // Con /u, \s ya incluye el espacio duro; los de ancho cero no son espacios para PCRE.
        $texto = (string) preg_replace('/[\s\x{200B}\x{FEFF}]+/u', ' ', $texto);

        // trim al final: antes de reemplazar, no vería el espacio duro.
        return trim($texto);
    }
}
