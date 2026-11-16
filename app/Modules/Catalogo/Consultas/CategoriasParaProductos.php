<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Actions\ActivarProductoDesdeMaestro;
use App\Modules\Catalogo\Models\Categoria;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Las categorías en las que el administrador puede poner un producto no
 * farmacéutico (HU-04.2): activas, de la droguería actual, y nunca la de los
 * medicamentos. Una sola definición para la lista del formulario y para la
 * validación de la acción.
 */
final class CategoriasParaProductos
{
    /** @return Collection<int, Categoria> en el orden del menú */
    public function todas(): Collection
    {
        return $this->elegibles()->orderBy('orden')->orderBy('nombre')->get(['id', 'nombre']);
    }

    public function buscar(?int $categoriaId): ?Categoria
    {
        return $categoriaId === null ? null : $this->elegibles()->whereKey($categoriaId)->first();
    }

    /** @return Builder<Categoria> */
    private function elegibles(): Builder
    {
        return Categoria::query()
            ->where('activa', true)
            ->where('slug', '!=', ActivarProductoDesdeMaestro::SLUG_CATEGORIA);
    }
}
