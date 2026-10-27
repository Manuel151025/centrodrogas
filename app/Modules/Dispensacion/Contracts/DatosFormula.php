<?php

declare(strict_types=1);

namespace App\Modules\Dispensacion\Contracts;

use App\Modules\Shared\Enums\EstadoFormula;
use DateTimeImmutable;

/**
 * Una fórmula adjunta a un pedido, tal como la entrega Formulas: su estado,
 * los productos que el director técnico aprobó en ella y cuándo vence.
 *
 * La vigencia se decide por `venceAt` contra el "ahora" del motor (R08), no
 * por el estado: una fórmula validada cuya fecha pasó no respalda nada aunque
 * ningún job la haya marcado vencida. R07 (cantidades aprobadas y ya
 * dispensadas) y el titular de la fórmula llegan con el módulo Formulas.
 */
final readonly class DatosFormula
{
    /** @param  list<int>  $productosAprobados */
    public function __construct(
        public EstadoFormula $estado,
        public array $productosAprobados,
        public DateTimeImmutable $venceAt,
    ) {}
}
