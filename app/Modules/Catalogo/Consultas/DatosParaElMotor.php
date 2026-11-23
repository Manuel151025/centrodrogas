<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Dispensacion\Contracts\DatosProducto;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Modules\Shared\Valores\Pesos;
use LogicException;

/**
 * Cómo ve el motor a un producto de Catalogo: una sola traducción para las
 * acciones que le preguntan (cambiar el precio, publicar). Un producto sin
 * maestro es de venta libre, está clasificado y no tiene precio máximo.
 */
final class DatosParaElMotor
{
    /** @param  string|null  $precio  otro precio que el guardado (el que se quiere poner) */
    public static function de(Producto $producto, ?CatalogoMaestro $maestro, ?string $precio = null): DatosProducto
    {
        // Falla cerrado: un medicamento sin su maestro se vería como venta libre.
        if ($producto->catalogo_maestro_id !== $maestro?->id) {
            throw new LogicException("El producto #{$producto->id} y el maestro recibido no corresponden: no se le puede preguntar al motor.");
        }

        $maximo = $maestro?->precio_maximo_regulado;

        return new DatosProducto(
            productoId: $producto->id,
            esMedicamento: $maestro !== null,
            condicionVenta: $maestro?->condicion_venta ?? CondicionVenta::VentaLibre,
            clasificado: $maestro === null || ! $maestro->porClasificar(),
            precio: Pesos::desde($precio ?? (string) $producto->precio),
            precioMaximoRegulado: $maximo === null ? null : Pesos::desde((string) $maximo),
        );
    }

    /**
     * Un medicamento del maestro que todavía no es producto, con el precio
     * que se le quiere poner: al activarlo (HU-04.1) o al importar una lista
     * (HU-05.2).
     */
    public static function deMaestro(CatalogoMaestro $maestro, string $precio): DatosProducto
    {
        $maximo = $maestro->precio_maximo_regulado;

        return new DatosProducto(
            productoId: 0,
            esMedicamento: true,
            condicionVenta: $maestro->condicion_venta,
            clasificado: ! $maestro->porClasificar(),
            precio: Pesos::desde($precio),
            precioMaximoRegulado: $maximo === null ? null : Pesos::desde((string) $maximo),
        );
    }
}
