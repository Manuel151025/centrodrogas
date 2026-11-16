<?php

namespace App\Modules\Catalogo\Exceptions;

use DomainException;

/**
 * Un producto no farmacéutico no se puede crear así (HU-04.2). `campo` dice a
 * qué dato del formulario corresponde. `parecidos`, cuando el nombre se parece
 * a medicamentos del maestro: nombre comercial, principio activo y CUM de cada
 * uno, para mostrarlos.
 */
final class ProductoRechazado extends DomainException
{
    /** @param list<array{cum: string, nombre: string, principio_activo: string}> $parecidos */
    private function __construct(string $mensaje, public readonly string $campo, public readonly array $parecidos = [])
    {
        parent::__construct($mensaje);
    }

    public static function datoInvalido(string $campo, string $mensaje): self
    {
        return new self($mensaje, $campo);
    }

    public static function precioInvalido(): self
    {
        return new self('Escribe el precio de venta en pesos, mayor que cero, con hasta dos decimales (por ejemplo, 45900 o 45900,50).', 'precio');
    }

    public static function categoriaInvalida(): self
    {
        return new self('Elige una de las categorías de la lista.', 'categoria');
    }

    /** @param list<array{cum: string, nombre: string, principio_activo: string}> $parecidos */
    public static function pareceMedicamento(array $parecidos): self
    {
        return new self('Este producto se parece a medicamentos del INVIMA. Si es un medicamento, actívalo desde el maestro; si no lo es, confírmalo para seguir.', 'nombre', $parecidos);
    }
}
