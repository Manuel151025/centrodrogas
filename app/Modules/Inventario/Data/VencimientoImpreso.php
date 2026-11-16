<?php

namespace App\Modules\Inventario\Data;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * La fecha de vencimiento como viene impresa en la caja (HU-04.3):
 * «30/06/2027», «2027-06-30», o solo mes y año, «06/2027» o «2027-06». Si solo
 * trae mes y año, vence el último día de ese mes (criterio 4) y se recuerda
 * que fue así: el acta dice qué se leyó.
 *
 * Una fecha que no existe («31/02/2027») se rechaza, no se corre en silencio
 * a otra.
 */
final readonly class VencimientoImpreso
{
    private function __construct(public DateTimeImmutable $fecha, public bool $soloMes) {}

    /** @throws InvalidArgumentException con un mensaje para la persona */
    public static function desde(string $escrito): self
    {
        $texto = trim($escrito);

        $partes = match (true) {
            preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $texto, $m) === 1 => [(int) $m[3], (int) $m[2], (int) $m[1]],
            preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $texto, $m) === 1 => [(int) $m[1], (int) $m[2], (int) $m[3]],
            preg_match('#^(\d{1,2})/(\d{4})$#', $texto, $m) === 1 => [(int) $m[2], (int) $m[1], null],
            preg_match('#^(\d{4})-(\d{1,2})$#', $texto, $m) === 1 => [(int) $m[1], (int) $m[2], null],
            default => throw new InvalidArgumentException('Escriba el vencimiento como viene en la caja: 30/06/2027, o solo 06/2027 si no trae el día.'),
        };

        [$anio, $mes, $dia] = $partes;
        $soloMes = $dia === null;

        if ($mes < 1 || $mes > 12) {
            throw new InvalidArgumentException('Ese mes no existe: revise el vencimiento.');
        }

        $dia ??= (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $anio, $mes)))->format('t');
        if (! checkdate($mes, $dia, $anio)) {
            throw new InvalidArgumentException('Esa fecha no existe: revise el vencimiento.');
        }

        return new self(new DateTimeImmutable(sprintf('%04d-%02d-%02d', $anio, $mes, $dia)), $soloMes);
    }
}
