<?php

namespace App\Modules\Inventario\Exceptions;

use DomainException;

/** No se registró la baja por vencimiento (HU-04.7). `campo` dice a qué dato del formulario corresponde. */
final class BajaRechazada extends DomainException
{
    private function __construct(string $mensaje, public readonly string $campo)
    {
        parent::__construct($mensaje);
    }

    public static function dato(string $campo, string $mensaje): self
    {
        return new self($mensaje, $campo);
    }

    public static function todaviaSeVende(string $numeroLote): self
    {
        return new self("El lote {$numeroLote} todavía se puede vender: no se da de baja.", 'lotes');
    }

    public static function cambio(string $numeroLote): self
    {
        return new self("El lote {$numeroLote} cambió desde que abrió la lista (se vendió, se ajustó o ya se dio de baja). Revise las unidades y vuelva a marcarlo.", 'lotes');
    }

    public static function sinUnidades(string $numeroLote): self
    {
        return new self("El lote {$numeroLote} ya no tiene unidades (se vendió, se ajustó o ya se dio de baja). Vuelva a abrir la lista.", 'lotes');
    }
}
