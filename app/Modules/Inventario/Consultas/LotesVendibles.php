<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Dispensacion\MotorReglasDispensacion;
use App\Modules\Inventario\Models\Lote;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * La única definición de "vendible" (R12): un lote disponible, con unidades, y
 * cuya fecha de vencimiento alcanza el vencimiento mínimo de su producto. La
 * usan el FEFO, la disponibilidad y la recepción.
 *
 * El vencimiento mínimo es hoy más los días de vida útil que exige el motor,
 * que distingue medicamentos de lo demás. Qué es medicamento lo dice Catalogo,
 * y se pregunta por lo que NO lo es: un producto que no aparezca se trata
 * como medicamento.
 *
 * Se decide por fecha y no por estado: un lote `disponible` cuya fecha ya no
 * alcanza no se vende aunque ningún job lo haya marcado `vencido`.
 */
final class LotesVendibles
{
    public function __construct(
        private readonly ConsultaCatalogo $catalogo,
        private readonly MotorReglasDispensacion $motor,
    ) {}

    /**
     * Los lotes vendibles de esos productos en el día dado.
     *
     * @param  list<int>  $productoIds
     * @return Builder<Lote>
     */
    public function de(array $productoIds, DateTimeInterface $hoy): Builder
    {
        $noFarmaceuticos = $this->catalogo->noFarmaceuticos($productoIds);

        // `>=` es "alcanza" (ver alcanza()): vencer justo el día mínimo todavía sirve.
        return Lote::query()
            ->whereIn('producto_id', $productoIds)
            ->conUnidadesDisponibles()
            ->where(fn (Builder $porTipo) => $porTipo
                ->where(fn (Builder $medicamentos) => $medicamentos
                    ->whereNotIn('producto_id', $noFarmaceuticos)
                    ->where('fecha_vencimiento', '>=', $this->vencimientoMinimo(true, $hoy)))
                ->orWhere(fn (Builder $otros) => $otros
                    ->whereIn('producto_id', $noFarmaceuticos)
                    ->where('fecha_vencimiento', '>=', $this->vencimientoMinimo(false, $hoy))));
    }

    /**
     * Si un lote que vence ese día alcanza para venderse —o para recibirse—
     * en el día dado. Es la misma frontera que de(), para un solo lote.
     */
    public function alcanza(bool $esMedicamento, DateTimeInterface $vence, DateTimeInterface $hoy): bool
    {
        return $vence->format('Y-m-d') >= $this->vencimientoMinimo($esMedicamento, $hoy);
    }

    /** La fecha de vencimiento más temprana que se puede vender o recibir en el día dado. */
    public function vencimientoMinimo(bool $esMedicamento, DateTimeInterface $hoy): string
    {
        $dias = $this->motor->diasMinimosDeVidaUtil($esMedicamento);

        return (new DateTimeImmutable(Lote::dia($hoy)))->modify("+{$dias} days")->format('Y-m-d');
    }
}
