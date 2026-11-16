<?php

namespace App\Modules\Inventario\Exceptions;

use DomainException;

/**
 * La recepción no se pudo registrar porque falta o está mal un dato: no se
 * guardó nada, ni acta ni lotes. Es distinto de un lote rechazado por la
 * revisión técnica, que sí queda en el acta. `linea` es la posición del lote
 * en el formulario (desde 0), o null si el dato es de la cabecera.
 */
final class RecepcionRechazada extends DomainException
{
    private function __construct(string $mensaje, public readonly string $campo, public readonly ?int $linea = null)
    {
        parent::__construct($mensaje);
    }

    public static function cabecera(string $campo, string $mensaje): self
    {
        return new self($mensaje, $campo);
    }

    public static function linea(int $linea, string $campo, string $mensaje): self
    {
        return new self($mensaje, $campo, $linea);
    }
}
