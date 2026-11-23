<?php

namespace App\Modules\Inventario\Exceptions;

use DomainException;

/** La recepción técnica rechaza el lote (Res. 1403 de 2007). No se registró nada. */
final class EntradaRechazada extends DomainException
{
    public static function vidaUtilInsuficiente(string $numeroLote, string $vence, string $minimo): self
    {
        return new self("El lote {$numeroLote} vence el {$vence} y no se podría vender: solo se recibe lo que vence el {$minimo} o después.");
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
        return new self("El proveedor #{$proveedorId} no existe en esta droguería.");
    }

    public static function proveedorNoAutorizado(): self
    {
        return new self('Este proveedor no está autorizado: está inactivo, el regente no lo ha verificado o su autorización venció o se revocó.');
    }

    public static function tipoNoEsEntrada(string $tipo): self
    {
        return new self("Un lote solo entra por compra o por inventario inicial; llegó «{$tipo}».");
    }

    public static function noAdmitido(string $porQue): self
    {
        return new self($porQue);
    }

    public static function inicialConProveedor(): self
    {
        return new self('El inventario inicial es lo que ya estaba en los estantes: no viene de un proveedor.');
    }

    public static function costo(string $costo): self
    {
        return new self("El costo unitario tiene que ser un valor en pesos no negativo con hasta dos decimales; llegó «{$costo}».");
    }
}
