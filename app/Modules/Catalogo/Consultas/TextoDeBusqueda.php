<?php

namespace App\Modules\Catalogo\Consultas;

/**
 * Cómo se compara texto de medicamentos en Catalogo: mayúsculas, sin tildes y
 * con un solo espacio normal, como escribe el INVIMA. Aguanta el texto pegado
 * de un PDF (tildes descompuestas, espacios duros y de ancho cero).
 *
 * Lo usan la lista de control especial y el buscador del maestro: una sola
 * definición de «el mismo texto».
 */
final class TextoDeBusqueda
{
    public static function normalizar(string $texto): string
    {
        $texto = mb_scrub($texto, 'UTF-8');
        $texto = strtr(mb_strtoupper($texto, 'UTF-8'), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
        $texto = (string) preg_replace('/\p{Mn}+/u', '', $texto);
        // Con /u, \s ya incluye el espacio duro; los de ancho cero no son espacios para PCRE.
        $texto = (string) preg_replace('/[\s\x{200B}\x{FEFF}]+/u', ' ', $texto);

        // trim al final: antes de reemplazar, no vería el espacio duro.
        return trim($texto);
    }

    /**
     * Las palabras de un texto. Las letras pegadas a números se separan
     * («ACETAMINOFEN500MG» → ACETAMINOFEN, 500, MG), como lo escribe a veces el
     * INVIMA; pero un trozo corto que mezcla letras y números es un nombre en
     * sí mismo y se conserva también entero («B12», «Q10», «D3»): separado,
     * «vitamina b12» buscaría solo «12».
     *
     * @return list<string>
     */
    public static function palabras(string $texto): array
    {
        $palabras = [];

        foreach (preg_split('/[^A-Z0-9]+/', self::normalizar($texto), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $trozo) {
            $partes = preg_split('/(?<=[A-Z])(?=[0-9])|(?<=[0-9])(?=[A-Z])/', $trozo) ?: [$trozo];

            if (count($partes) > 1 && strlen($trozo) <= 6) {
                $palabras[] = $trozo;
            }

            array_push($palabras, ...$partes);
        }

        return $palabras;
    }
}
