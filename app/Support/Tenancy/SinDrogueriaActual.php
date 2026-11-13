<?php

namespace App\Support\Tenancy;

use LogicException;

final class SinDrogueriaActual extends LogicException
{
    public function __construct(?string $mensaje = null)
    {
        parent::__construct($mensaje ??
            'No hay droguería actual: toda consulta sobre datos de una droguería necesita saber cuál. '
            .'Establécela con DrogueriaActual::establecer() antes de consultar.'
        );
    }

    public static function delSitio(int $activas): self
    {
        return new self($activas === 0
            ? 'El sitio no tiene droguería: no hay ninguna activa. Corre php artisan db:seed con DROGUERIA_* en el entorno.'
            : 'Hay más de una droguería activa y el sitio todavía no sabe cuál es la suya (se resolverá por dominio).');
    }
}
