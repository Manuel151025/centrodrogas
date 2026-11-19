<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\CatalogoMaestro;
use Illuminate\Support\Facades\DB;

/**
 * El índice de palabras del maestro (HU-03.3): qué palabras tiene cada
 * presentación en lo que se puede buscar. Lo reconstruyen la importación del
 * INVIMA (que escribe sin eventos de Eloquent, y además repara lo que esté sin
 * indexar), el modelo al guardarse y `catalogo:reindexar`, con esta misma
 * función: una sola definición de «lo que se busca».
 */
final class IndiceDePalabras
{
    /**
     * Los campos en los que se busca: los que R04 deja mostrar y que nombran el
     * producto. Nunca el código ATC ni la vía.
     */
    public const CAMPOS = ['nombre_comercial', 'principio_activo', 'concentracion', 'forma_farmaceutica', 'laboratorio'];

    /**
     * Borra y vuelve a escribir las palabras de estas presentaciones, todo o
     * nada: dentro de otra transacción es un punto de guardado, y si el INSERT
     * falla no quedan sin palabras.
     *
     * @param  list<int>  $maestroIds
     */
    public function reconstruir(array $maestroIds): void
    {
        if ($maestroIds === []) {
            return;
        }

        DB::transaction(function () use ($maestroIds): void {
            DB::table('maestro_palabras')->whereIn('catalogo_maestro_id', $maestroIds)->delete();

            $filas = [];
            // Sin el global scope: el índice es de todo el maestro, también las referencias locales de
            // cada droguería (HU-03.6). Quien busca vuelve a leer los resultados con el scope.
            foreach (CatalogoMaestro::withoutGlobalScope('visibles')->whereKey($maestroIds)->get(['id', ...self::CAMPOS]) as $maestro) {
                $delNombre = array_flip(TextoDeBusqueda::palabras((string) $maestro->nombre_comercial));

                foreach (self::palabrasDe($maestro) as $palabra) {
                    $filas[] = ['palabra' => $palabra, 'catalogo_maestro_id' => $maestro->id, 'en_nombre' => isset($delNombre[$palabra])];
                }
            }

            foreach (array_chunk($filas, 5000) as $bloque) {
                DB::table('maestro_palabras')->insert($bloque);
            }
        });
    }

    /**
     * De estas presentaciones, las que no tienen ninguna palabra en el índice:
     * las que se cargaron antes de que existiera el buscador.
     *
     * @param  list<int>  $maestroIds
     * @return list<int>
     */
    public function sinIndexar(array $maestroIds): array
    {
        if ($maestroIds === []) {
            return [];
        }

        $indexados = DB::table('maestro_palabras')->whereIn('catalogo_maestro_id', $maestroIds)->distinct()->pluck('catalogo_maestro_id')->all();

        return array_values(array_diff($maestroIds, $indexados));
    }

    /**
     * Las palabras que se pueden buscar: de tres letras o más, o números. Las
     * más cortas («X», «MG», «DE») no las busca BuscarEnMaestro, e indexarlas
     * solo hacía más lenta la importación.
     *
     * @return list<string> sin repetir, de hasta 60 caracteres
     */
    public static function palabrasDe(CatalogoMaestro $maestro): array
    {
        $texto = implode(' ', array_map(fn (string $campo): string => (string) $maestro->getAttribute($campo), self::CAMPOS));

        return array_values(array_unique(array_map(
            fn (string $palabra): string => mb_substr($palabra, 0, 60),
            array_filter(TextoDeBusqueda::palabras($texto), fn (string $palabra): bool => self::buscable($palabra)),
        )));
    }

    /** La regla de qué palabra se busca: la comparten el índice y el buscador. */
    public static function buscable(string $palabra): bool
    {
        return self::esNumero($palabra) || strlen($palabra) >= 3;
    }

    /** Un número se busca solo igual: 50 mg no es 500 mg. */
    public static function esNumero(string $palabra): bool
    {
        return ctype_digit($palabra);
    }
}
