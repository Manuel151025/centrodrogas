<?php

namespace App\Modules\Identidad\Enums;

/**
 * Lo que un usuario autoriza (doc 03 §6.3, RF01-06, RF01-07).
 *
 * `datos_salud` es un consentimiento aparte y específico: la Ley 1581 de 2012
 * trata los datos de salud como sensibles y nadie está obligado a autorizarlo.
 */
enum TipoConsentimiento: string
{
    case DatosPersonales = 'datos_personales';
    case DatosSalud = 'datos_salud';
    case Terminos = 'terminos';
    case Marketing = 'marketing';

    public function etiqueta(): string
    {
        return match ($this) {
            self::DatosPersonales => 'Tratamiento de datos personales',
            self::DatosSalud => 'Tratamiento de datos de salud',
            self::Terminos => 'Términos y condiciones',
            self::Marketing => 'Comunicaciones comerciales',
        };
    }
}
