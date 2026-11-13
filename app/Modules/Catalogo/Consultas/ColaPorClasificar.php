<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Consulta;
use Illuminate\Support\Collection;

/**
 * La cola del regente (HU-03.2, criterio 4), en dos partes:
 *
 * - **activados**: lo que la droguería ya activó, porque es lo que se va a
 *   vender. Son pocos y van siempre arriba.
 * - **resto**: el resto del maestro, paginado en orden de nombre con el índice
 *   (clasificado_at, nombre_comercial). Mezclarlos en una sola lista ordenada
 *   por «activado» obligaba a ordenar las 37.000 filas en cada página (~480 ms).
 *
 * Se busca por nombre comercial, principio activo o CUM, con LIKE y los
 * comodines escapados; la búsqueda tolerante a errores es HU-03.3.
 */
final class ColaPorClasificar
{
    public const POR_PAGINA = 25;

    public const MAXIMO_ACTIVADOS = 100;

    /** @return Collection<int, CatalogoMaestro> */
    public function activados(string $texto = '', bool $soloPorClasificar = true): Collection
    {
        return $this->base($texto, $soloPorClasificar)
            ->whereIn('id', $this->idsActivados())
            ->orderBy('nombre_comercial')
            ->orderBy('id')
            ->limit(self::MAXIMO_ACTIVADOS)
            ->get();
    }

    /** @return LengthAwarePaginator<int, CatalogoMaestro> */
    public function resto(string $texto = '', bool $soloPorClasificar = true, int $pagina = 1): LengthAwarePaginator
    {
        return $this->base($texto, $soloPorClasificar)
            ->whereNotIn('id', $this->idsActivados())
            ->orderBy('nombre_comercial')
            ->orderBy('id')
            ->paginate(self::POR_PAGINA, page: $pagina);
    }

    /** @return Builder<CatalogoMaestro> */
    private function base(string $texto, bool $soloPorClasificar): Builder
    {
        $texto = trim($texto);

        return CatalogoMaestro::query()
            ->when($soloPorClasificar, fn (Builder $consulta) => $consulta->whereNull('clasificado_at'))
            ->when($texto !== '', function (Builder $consulta) use ($texto): void {
                $patron = '%'.addcslashes($texto, '%_\\').'%';
                $consulta->where(fn (Builder $o) => $o->where('nombre_comercial', 'like', $patron)
                    ->orWhere('principio_activo', 'like', $patron)
                    ->orWhere('cum', 'like', $patron));
            });
    }

    /**
     * Los maestros con producto en la droguería actual. toBase() aplica el
     * ámbito de la droguería (y deja fuera los productos borrados).
     */
    private function idsActivados(): Consulta
    {
        return Producto::query()->select('catalogo_maestro_id')->whereNotNull('catalogo_maestro_id')->toBase();
    }
}
