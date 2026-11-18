<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\CodigoBarras;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Los códigos de barras de la droguería, para revisarlos y quitar los mal
 * asociados (HU-03.4). Quién asoció cada uno se pregunta al proveedor de
 * autenticación: Catalogo no conoce el modelo de Identidad.
 */
final class CodigosDelPanel
{
    public const LIMITE = 100;

    /** @return Collection<int, array{id: int, codigo: string, nombre: string, medicamento: bool, asociado_por: string, asociado_el: string}> los más recientes primero */
    public function buscar(string $texto = ''): Collection
    {
        $texto = trim($texto);
        $like = '%'.addcslashes($texto, '%_\\').'%';
        $digitos = (string) preg_replace('/\D+/', '', $texto);

        $codigos = CodigoBarras::query()
            ->with(['maestro:id,nombre_comercial', 'producto:id,nombre'])
            ->when($texto !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($like, $digitos) {
                $q->whereHas('maestro', fn (Builder $m) => $m->where('nombre_comercial', 'like', $like))
                    ->orWhereHas('producto', fn (Builder $p) => $p->where('nombre', 'like', $like));
                if ($digitos !== '') {
                    // Guardado con ceros de relleno: el número escrito puede estar en cualquier parte.
                    $q->orWhere('codigo', 'like', '%'.$digitos.'%');
                }
            }))
            ->latest('id')
            ->limit(self::LIMITE)
            ->get();

        $proveedor = Auth::guard('web')->getProvider();
        $nombres = $codigos->pluck('asociado_por')->unique()->mapWithKeys(function (int $id) use ($proveedor) {
            $usuario = $proveedor->retrieveById($id);

            return [$id => trim($usuario?->getAttribute('nombre').' '.$usuario?->getAttribute('apellidos')) ?: "Usuario #{$id}"];
        });

        return $codigos->map(fn (CodigoBarras $c): array => [
            'id' => $c->id,
            'codigo' => $c->paraLeer(),
            'nombre' => $c->nombreDelDestino(),
            'medicamento' => $c->catalogo_maestro_id !== null,
            'asociado_por' => $nombres[$c->asociado_por],
            'asociado_el' => $c->created_at?->format('d/m/Y') ?? '',
        ]);
    }
}
