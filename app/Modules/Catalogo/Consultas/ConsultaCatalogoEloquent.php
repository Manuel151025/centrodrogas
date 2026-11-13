<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Contracts\ProductoCatalogo;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Shared\Enums\CondicionVenta;
use LogicException;

final class ConsultaCatalogoEloquent implements ConsultaCatalogo
{
    public function noFarmaceuticos(array $productoIds): array
    {
        if ($productoIds === []) {
            return [];
        }

        return Producto::query()->whereKey($productoIds)->noFarmaceuticos()->pluck('id')->all();
    }

    public function producto(int $productoId): ?ProductoCatalogo
    {
        // El global scope deja solo la droguería actual; SoftDeletes, los vigentes.
        $producto = Producto::query()->with('maestro')->find($productoId);

        if ($producto === null) {
            return null;
        }

        if (! $producto->esMedicamento()) {
            return new ProductoCatalogo(
                id: $producto->id,
                nombre: $producto->nombre,
                esMedicamento: false,
                condicionVenta: CondicionVenta::VentaLibre,
                clasificado: true,
                requiereCadenaFrio: false,
                precio: $producto->precio,
                precioMaximoRegulado: null,
                publicado: $producto->publicado,
            );
        }

        // Falla cerrado: un medicamento cuyo maestro no carga nunca se
        // reporta como venta libre ni como si no necesitara frío.
        $maestro = $producto->maestro
            ?? throw new LogicException("El producto #{$producto->id} es un medicamento y su maestro no carga: no se puede saber cómo se vende.");

        return new ProductoCatalogo(
            id: $producto->id,
            // El nombre de un medicamento es el del maestro: si el INVIMA lo cambia, cambia aquí.
            nombre: $maestro->nombre_comercial,
            esMedicamento: true,
            condicionVenta: $maestro->condicion_venta,
            clasificado: ! $maestro->porClasificar(),
            requiereCadenaFrio: $maestro->requiere_cadena_frio,
            precio: $producto->precio,
            precioMaximoRegulado: $maestro->precio_maximo_regulado,
            publicado: $producto->publicado,
        );
    }
}
