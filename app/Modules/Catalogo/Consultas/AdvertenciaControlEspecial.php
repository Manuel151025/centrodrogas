<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\PrincipioControlEspecial;
use App\Modules\Shared\Enums\CondicionVenta;

/**
 * La lista de control especial frente al maestro (HU-03.2, criterio 3).
 *
 * Compara por palabra completa y sin tildes: «MORFINA» aparece en «MORFINA
 * SULFATO PENTAHIDRATO» y en «CODEINA + MORFINA», pero no en «HIDROMORFINA»
 * (que va en la lista con su propio nombre). Por palabra y no por pedazo de
 * texto: un nombre corto avisaría en medio maestro, y un aviso que salta
 * siempre enseña a escribir motivos de relleno.
 *
 * No reconoce sinónimos («PETIDINA» y «MEPERIDINA» son la misma sustancia):
 * si el INVIMA usa otro nombre, ese nombre va también en la lista.
 */
final class AdvertenciaControlEspecial
{
    /** @return list<string> los principios de la lista que aparecen */
    public function para(string $principioActivo): array
    {
        $texto = PrincipioControlEspecial::normalizar($principioActivo);

        return PrincipioControlEspecial::query()
            ->orderBy('nombre')
            ->pluck('nombre')
            ->filter(fn (string $nombre): bool => self::contiene($texto, $nombre))
            ->values()
            ->all();
    }

    /**
     * Cuántos medicamentos ya clasificados fuera de control especial contienen
     * este principio: lo clasificado antes de que estuviera en la lista, para
     * que el regente lo revise.
     */
    public function clasificadosFueraDeControlQueLoContienen(string $nombre): int
    {
        $nombre = PrincipioControlEspecial::normalizar($nombre);

        // El LIKE (sin tildes ni mayúsculas, por la colación) acota; la palabra completa decide.
        return CatalogoMaestro::query()
            ->whereNotNull('clasificado_at')
            ->where('condicion_venta', '!=', CondicionVenta::ControlEspecial->value)
            ->where('principio_activo', 'like', '%'.addcslashes($nombre, '%_\\').'%')
            ->pluck('principio_activo')
            ->filter(fn (string $principio): bool => self::contiene(PrincipioControlEspecial::normalizar($principio), $nombre))
            ->count();
    }

    private static function contiene(string $texto, string $nombre): bool
    {
        return preg_match('/(?<![\p{L}\p{N}])'.preg_quote($nombre, '/').'(?![\p{L}\p{N}])/u', $texto) === 1;
    }
}
