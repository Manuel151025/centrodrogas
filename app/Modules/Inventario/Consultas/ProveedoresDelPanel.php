<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Inventario\Models\Proveedor;
use Illuminate\Support\Collection;

/** Los proveedores de la droguería actual, para las pantallas del panel (HU-04.3a). */
final class ProveedoresDelPanel
{
    public const LIMITE = 100;

    /** @return Collection<int, Proveedor> por nombre; filtra por nombre o NIT si hay texto */
    public function buscar(string $texto = ''): Collection
    {
        $texto = trim($texto);
        // El NIT copiado de la factura trae el dígito de verificación al
        // final («890.903.938-8»): se busca por el número, sin él.
        $digitos = (string) preg_replace('/\D+/', '', (string) preg_replace('/\s*-\s*\d\s*$/', '', $texto));

        return Proveedor::query()
            ->when($texto !== '', fn ($consulta) => $consulta->where(function ($q) use ($texto, $digitos) {
                $q->where('nombre', 'like', '%'.addcslashes($texto, '%_\\').'%');
                if (strlen($digitos) >= 3) {
                    $q->orWhere('nit', 'like', $digitos.'%');
                }
            }))
            ->orderBy('nombre')
            ->limit(self::LIMITE)
            ->get();
    }

    /** @return Collection<int, Proveedor> los que reciben mercancía ese día (HU-04.3), por nombre */
    public function autorizados(\DateTimeInterface $dia): Collection
    {
        return Proveedor::query()->autorizadosEn($dia)->orderBy('nombre')->get(['id', 'nombre', 'nit']);
    }

    public function uno(int $proveedorId): ?Proveedor
    {
        return Proveedor::query()->find($proveedorId);
    }
}
