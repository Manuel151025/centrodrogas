<?php

namespace App\Modules\Identidad\Enums;

/**
 * Documentos de identidad con los que un usuario puede registrarse.
 *
 * SUPUESTO por confirmar: el doc 03 nombra la columna `tipo_documento` sin
 * listar valores. Estos son los documentos de persona de uso corriente en
 * Colombia, más el NIT para quien compra a nombre de una empresa. El código
 * de cada uno ante la DIAN es asunto de Facturacion, no de este enum.
 */
enum TipoDocumento: string
{
    case CedulaCiudadania = 'cedula_ciudadania';
    case CedulaExtranjeria = 'cedula_extranjeria';
    case TarjetaIdentidad = 'tarjeta_identidad';
    case Pasaporte = 'pasaporte';
    case PermisoProteccionTemporal = 'permiso_proteccion_temporal';
    case Nit = 'nit';

    public function etiqueta(): string
    {
        return match ($this) {
            self::CedulaCiudadania => 'Cédula de ciudadanía',
            self::CedulaExtranjeria => 'Cédula de extranjería',
            self::TarjetaIdentidad => 'Tarjeta de identidad',
            self::Pasaporte => 'Pasaporte',
            self::PermisoProteccionTemporal => 'Permiso por Protección Temporal',
            self::Nit => 'NIT',
        };
    }
}
