<?php

namespace App\Modules\Catalogo\Data;

/**
 * Cómo se comparan un CUM y un registro sanitario escritos a mano con los del
 * INVIMA (HU-03.6).
 */
final class CumYRegistro
{
    /** El registro sin espacios ni el prefijo «INVIMA», en SQL: «INVIMA 2026M-001» y «2026M-001» son el mismo. */
    public const REGISTRO_NORMALIZADO_SQL = "REPLACE(REPLACE(UPPER(registro_sanitario), 'INVIMA', ''), ' ', '')";

    public static function registro(string $registro): string
    {
        return str_replace(['INVIMA', ' '], '', mb_strtoupper($registro));
    }

    /** El CUM como lo trae el INVIMA: expediente-consecutivo, sin ceros a la izquierda. */
    public static function cum(string $cum): string
    {
        [$expediente, $consecutivo] = explode('-', $cum, 2);

        return ((string) (int) $expediente).'-'.((string) (int) $consecutivo);
    }
}
