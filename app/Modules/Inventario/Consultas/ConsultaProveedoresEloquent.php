<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Inventario\Contracts\ConsultaProveedores;
use App\Modules\Inventario\Models\Proveedor;

/** El global scope de Proveedor deja solo la droguería actual. */
final class ConsultaProveedoresEloquent implements ConsultaProveedores
{
    public function activos(): array
    {
        return Proveedor::query()->where('activo', true)->orderBy('nombre')->pluck('nombre', 'id')
            ->mapWithKeys(fn (string $nombre, int|string $id): array => [(int) $id => $nombre])->all();
    }

    public function nombre(int $proveedorId): ?string
    {
        $nombre = Proveedor::query()->whereKey($proveedorId)->value('nombre');

        return $nombre === null ? null : (string) $nombre;
    }
}
