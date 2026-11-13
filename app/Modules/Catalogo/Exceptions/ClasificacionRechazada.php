<?php

namespace App\Modules\Catalogo\Exceptions;

use DomainException;

/**
 * La clasificación de un medicamento no se puede guardar así (HU-03.2).
 * `campo` dice a qué dato del formulario corresponde.
 */
final class ClasificacionRechazada extends DomainException
{
    private function __construct(string $mensaje, public readonly string $campo)
    {
        parent::__construct($mensaje);
    }

    /** @param list<string> $principios */
    public static function controlEspecialSinMotivo(array $principios): self
    {
        $cuales = count($principios) === 1
            ? "{$principios[0]}, que está"
            : implode(', ', $principios).', que están';

        return new self("Este medicamento contiene {$cuales} en la lista de control especial. Para clasificarlo de otra forma, escribe el motivo.", 'motivo');
    }

    public static function dejaDeSerControlEspecialSinMotivo(): self
    {
        return new self('Este medicamento estaba clasificado como de control especial. Para clasificarlo de otra forma, escribe el motivo.', 'motivo');
    }

    public static function cambioMientrasTanto(): self
    {
        return new self('Los datos de este medicamento cambiaron mientras lo revisabas (por ejemplo, con la actualización del INVIMA). Revisa los datos nuevos y vuelve a guardar.', 'version');
    }

    public static function precioMaximoInvalido(): self
    {
        return new self('El precio máximo regulado tiene que ser un valor en pesos mayor que cero, con hasta dos decimales (por ejemplo, 12500 o 12500,50).', 'precioMaximo');
    }

    public static function principioInvalido(): self
    {
        return new self('Escribe el nombre del principio activo (de 3 a 255 caracteres).', 'nuevo');
    }
}
