<?php

namespace App\Modules\Inventario\Data;

use DateTimeImmutable;

/**
 * Lo que hay en los estantes el día que arranca el sistema (HU-05.7): los
 * lotes, quién los registra y firma, y la clave del formulario, para que
 * enviarlo dos veces no duplique el inventario.
 */
final readonly class InventarioDeEstantes
{
    /** @param list<LineaDeInventarioInicial> $lineas */
    public function __construct(
        public array $lineas,
        public int $registradoPor,
        public DateTimeImmutable $hoy,
        public ?string $observaciones = null,
        public ?string $claveIdempotencia = null,
    ) {}
}
