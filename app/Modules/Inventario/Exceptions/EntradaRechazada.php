<?php

namespace App\Modules\Inventario\Exceptions;

use DomainException;

/** La recepción técnica rechaza el lote (Res. 1403 de 2007). No se registró nada. */
final class EntradaRechazada extends DomainException
{
    public static function vencido(string $numeroLote, string $vence): self
    {
        return new self("El lote {$numeroLote} vence el {$vence}: no se recibe un producto vencido ni uno que vence hoy.");
    }

    public static function cantidad(int $cantidad): self
    {
        return new self("La cantidad recibida tiene que ser mayor que cero; llegó {$cantidad}.");
    }

    public static function sinDato(string $campo): self
    {
        return new self("La recepción necesita {$campo}.");
    }

    public static function productoAjeno(int $productoId): self
    {
        return new self("El producto #{$productoId} no existe en esta droguería.");
    }

    public static function proveedorAjeno(int $proveedorId): self
    {
        return new self("El proveedor #{$proveedorId} no existe en esta droguería o está inactivo.");
    }

    public static function costo(string $costo): self
    {
        return new self("El costo unitario tiene que ser un valor en pesos no negativo con hasta dos decimales; llegó «{$costo}».");
    }
}
