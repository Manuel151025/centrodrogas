<?php

namespace App\Modules\Identidad\Enums;

/** Profesión con la que el personal sanitario está inscrito (doc 03 §6.3, RF01-09). */
enum TipoPersonalSanitario: string
{
    case QuimicoFarmaceutico = 'quimico_farmaceutico';
    case Regente = 'regente';

    public function etiqueta(): string
    {
        return match ($this) {
            self::QuimicoFarmaceutico => 'Químico farmacéutico',
            self::Regente => 'Regente de farmacia',
        };
    }
}
