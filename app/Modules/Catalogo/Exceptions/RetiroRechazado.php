<?php

namespace App\Modules\Catalogo\Exceptions;

use DomainException;

/**
 * No se retiró el producto del catálogo (HU-04.9). `conflicto` dice si fue
 * porque otra persona lo cambió: entonces la pantalla carga lo actual.
 */
final class RetiroRechazado extends DomainException
{
    private function __construct(string $mensaje, public readonly bool $conflicto = false)
    {
        parent::__construct($mensaje);
    }

    public static function tieneUnidades(int $vendibles): self
    {
        $unidades = $vendibles === 1 ? '1 unidad que se puede vender' : "{$vendibles} unidades que se pueden vender";

        return new self("Todavía tiene {$unidades}. Véndalas, o ajuste el inventario si ya no están, antes de retirarlo.");
    }

    public static function tieneBloqueadas(int $bloqueadas): self
    {
        $unidades = $bloqueadas === 1 ? '1 unidad' : "{$bloqueadas} unidades";

        return new self("Tiene {$unidades} en lotes bloqueados (por una alerta sanitaria o un retiro). Resuélvalas antes de retirarlo: si no, quedarían sin camino.");
    }

    public static function desactualizado(): self
    {
        return new self('Otra persona cambió este producto mientras usted lo miraba. Ya se cargó lo actual: revise la ficha y vuelva a intentarlo.', true);
    }
}
