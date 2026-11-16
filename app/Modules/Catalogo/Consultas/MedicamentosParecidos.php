<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\CatalogoMaestro;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ¿Este producto no farmacéutico es en realidad un medicamento del maestro?
 * (HU-04.2). Es una alarma, no un buscador: basta con que UNA palabra
 * distintiva del nombre, la marca o la presentación sea una palabra del
 * nombre comercial o del principio activo de un medicamento. El buscador del
 * personal (BuscarEnMaestro) exige todas las palabras, y una sola que no
 * estuviera en el maestro («Acetaminofén 500 caja») la apagaba.
 *
 * - Palabras distintivas: de 4 letras o más, que no sean números ni estén en
 *   GENERICAS. Esa lista se calibró con el CSV real del INVIMA (39 163
 *   presentaciones) y un surtido típico de la droguería: son formas, sabores,
 *   empaques y palabras comunes que comparten un medicamento y un pañal
 *   («crema», «agua», «leche», «naranja», «tabletas»). Con ella, «Pañales
 *   etapa 3 Winny» o «Agua sin gas Cristal» no avisan, y «Dolex», «Advil»,
 *   «Electrolit», «Pedialyte» o «Leche de magnesia» sí.
 * - Solo palabras iguales, sin tolerar errores: lo que se previene es el
 *   descuido, no a alguien que escribe mal a propósito (ese tiene la bitácora).
 * - El laboratorio no cuenta: una marca de pañales puede ser también titular
 *   de registros sanitarios.
 */
final class MedicamentosParecidos
{
    public const LIMITE = 5;

    /** Cuántas presentaciones se revisan antes de quedarse con las que más se parecen. */
    private const CANDIDATOS = 200;

    public const GENERICAS = [
        // Formas y vías
        'CREMA', 'GEL', 'LOCION', 'POLVO', 'LIQUIDO', 'SOLUCION', 'GOTAS', 'JARABE', 'SUSPENSION', 'UNGUENTO', 'SPRAY',
        'TABLETA', 'TABLETAS', 'CAPSULA', 'CAPSULAS', 'COMPRIMIDO', 'COMPRIMIDOS', 'MASTICABLE', 'MASTICABLES', 'GRAGEAS',
        'ORAL', 'ORALES', 'BUCAL', 'DENTAL', 'NASAL', 'TOPICA', 'TOPICO', 'ESTERIL', 'QUIRURGICO', 'QUIRURGICA',
        // Empaques y cantidades
        'CAJA', 'FRASCO', 'PAQUETE', 'TUBO', 'BOLSA', 'BOTELLA', 'SOBRE', 'SOBRES', 'UNIDAD', 'UNIDADES', 'CONTENIDO',
        // Sabores
        'SABOR', 'NARANJA', 'FRESA', 'MENTA', 'LIMON', 'CEREZA', 'MANZANA', 'VAINILLA', 'MORA', 'MANGO', 'CHOCOLATE',
        // Lo que comparten un medicamento y un producto de aseo o de bebé
        'AGUA', 'LECHE', 'ACEITE', 'JABON', 'SHAMPOO', 'TALCO', 'BABY', 'BEBE', 'BEBES', 'INFANTIL', 'NINOS', 'NINAS',
        'ADULTO', 'ADULTOS', 'MUJER', 'HOMBRE',
        // Adjetivos y palabras comunes
        'PARA', 'CONTRA', 'SUAVE', 'TRIPLE', 'ACCION', 'PLUS', 'FORTE', 'ULTRA', 'EXTRA', 'MAXI', 'ADVANCE', 'NOCHE',
        'ORIGINAL', 'CLASICO', 'CLASICA', 'NATURAL', 'FRESCO', 'FRESCA', 'NUEVO', 'NUEVA',
    ];

    /**
     * Las presentaciones del maestro que se parecen, las que comparten más
     * palabras primero.
     *
     * @return Collection<int, CatalogoMaestro>
     */
    public function a(?string ...$textos): Collection
    {
        $distintivas = self::distintivas(implode(' ', array_map(fn (?string $t): string => (string) $t, $textos)));
        if ($distintivas === []) {
            return new Collection;
        }

        $candidatos = DB::table('maestro_palabras')
            ->whereIn('palabra', $distintivas)
            ->groupBy('catalogo_maestro_id')
            ->orderByRaw('count(*) desc, max(en_nombre) desc, catalogo_maestro_id')
            ->limit(self::CANDIDATOS)
            ->pluck('catalogo_maestro_id')
            ->all();

        // El índice también tiene concentración, forma y laboratorio: cuenta
        // solo lo que nombra el medicamento.
        $buscadas = array_flip($distintivas);

        return CatalogoMaestro::query()->whereKey($candidatos)->get()
            ->map(fn (CatalogoMaestro $m): array => [$m, count(array_intersect_key($buscadas, array_flip(
                TextoDeBusqueda::palabras($m->nombre_comercial.' '.$m->principio_activo)
            )))])
            ->filter(fn (array $par): bool => $par[1] > 0)
            ->sort(fn (array $a, array $b): int => [$b[1], $a[0]->nombre_comercial] <=> [$a[1], $b[0]->nombre_comercial])
            ->take(self::LIMITE)
            ->map(fn (array $par): CatalogoMaestro => $par[0])
            ->values();
    }

    /** @return list<string> */
    public static function distintivas(string $texto): array
    {
        $genericas = array_flip(self::GENERICAS);

        return array_values(array_unique(array_filter(
            TextoDeBusqueda::palabras($texto),
            fn (string $palabra): bool => strlen($palabra) >= 4 && ! ctype_digit($palabra) && ! isset($genericas[$palabra]),
        )));
    }
}
