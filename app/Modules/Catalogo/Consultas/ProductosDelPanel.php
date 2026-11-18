<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Los productos de la droguería actual, para la lista y la ficha del panel
 * (HU-04.4). El nombre de un medicamento es el del maestro (R04).
 */
final class ProductosDelPanel
{
    public const LIMITE = 100;

    /**
     * @param  bool  $sobreElMaximo  solo los medicamentos con el precio por encima
     *                               del máximo regulado: R05 no los deja vender ni publicar
     * @return Collection<int, Producto> por nombre; filtra por nombre, nombre del maestro o CUM
     */
    public function buscar(string $texto = '', bool $sobreElMaximo = false): Collection
    {
        $texto = trim($texto);
        $like = '%'.addcslashes($texto, '%_\\').'%';

        return Producto::query()
            ->with(['maestro:id,cum,nombre_comercial,principio_activo,concentracion,forma_farmaceutica,condicion_venta,precio_maximo_regulado', 'categoria:id,nombre'])
            ->when($texto !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('nombre', 'like', $like)
                ->orWhereHas('maestro', fn (Builder $m) => $m->where('nombre_comercial', 'like', $like)->orWhere('cum', 'like', addcslashes($texto, '%_\\').'%'))))
            // decimal(12,2) contra decimal(12,2): MySQL compara como número exacto.
            ->when($sobreElMaximo, fn (Builder $q) => $q->whereHas('maestro', fn (Builder $m) => $m->whereNotNull('precio_maximo_regulado')->whereColumn('productos.precio', '>', 'catalogo_maestro.precio_maximo_regulado')))
            ->orderBy('nombre')
            ->limit(self::LIMITE)
            ->get();
    }

    public function uno(int $productoId): ?Producto
    {
        return Producto::query()->with(['maestro', 'categoria:id,nombre'])->find($productoId);
    }
}
