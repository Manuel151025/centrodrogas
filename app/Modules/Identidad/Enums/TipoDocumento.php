<?php

namespace App\Modules\Identidad\Enums;

/**
 * Documentos de identidad de una persona.
 *
 * Clasifica, no decide: con cuáles se puede ser titular de una cuenta lo
 * dice User::DOCUMENTOS_DE_TITULAR. La tarjeta de identidad existe —es la
 * de los menores y aparecerá como documento del paciente en una fórmula—,
 * pero nunca identifica al titular.
 *
 * El código de cada uno ante la DIAN es asunto de Facturacion, no de este enum.
 */
enum TipoDocumento: string
{
    case CedulaCiudadania = 'cedula_ciudadania';
    case CedulaExtranjeria = 'cedula_extranjeria';
    case TarjetaIdentidad = 'tarjeta_identidad';
    case Pasaporte = 'pasaporte';
    case PermisoProteccionTemporal = 'permiso_proteccion_temporal';

    public function etiqueta(): string
    {
        return match ($this) {
            self::CedulaCiudadania => 'Cédula de ciudadanía',
            self::CedulaExtranjeria => 'Cédula de extranjería',
            self::TarjetaIdentidad => 'Tarjeta de identidad',
            self::Pasaporte => 'Pasaporte',
            self::PermisoProteccionTemporal => 'Permiso por Protección Temporal',
        };
    }
}
