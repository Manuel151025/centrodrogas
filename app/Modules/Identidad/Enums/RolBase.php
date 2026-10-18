<?php

namespace App\Modules\Identidad\Enums;

/**
 * Los roles base de RF02-01. Un usuario puede tener varios a la vez (RF02-03):
 * el propietario suele ser administrador, director técnico y vendedor.
 *
 * Los roles agrupan permisos; el código pregunta por permisos, nunca por
 * roles (`can('formulas.validar')`, no `hasRole('director_tecnico')`).
 */
enum RolBase: string
{
    case Cliente = 'cliente';
    case Vendedor = 'vendedor';
    case DirectorTecnico = 'director_tecnico';
    case Domiciliario = 'domiciliario';
    case Administrador = 'administrador';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Cliente => 'Cliente',
            self::Vendedor => 'Vendedor',
            self::DirectorTecnico => 'Director técnico',
            self::Domiciliario => 'Domiciliario',
            self::Administrador => 'Administrador',
        };
    }
}
