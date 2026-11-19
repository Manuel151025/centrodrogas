<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Dispensacion\MotorReglasDispensacion;
use App\Modules\Inventario\Enums\EstadoLote;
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
 *
 * Y solo de productos vigentes: los lotes de un producto retirado del
 * catálogo salen de la venta (HU-04.9, decisión del propietario).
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
        // Una sola pregunta a Catalogo: qué productos siguen vigentes y de qué tipo. Un producto
        // retirado del catálogo (borrado) no está en ninguna lista y no se vende (HU-04.9).
        $tipos = $this->catalogo->vigentesPorTipo($productoIds);

        // `>=` es "alcanza" (ver alcanza()): vencer justo el día mínimo todavía sirve.
        return Lote::query()
            ->conUnidadesDisponibles()
            ->where(fn (Builder $porTipo) => $porTipo
                ->where(fn (Builder $medicamentos) => $medicamentos
                    ->whereIn('producto_id', $tipos['medicamentos'])
                    ->where('fecha_vencimiento', '>=', $this->vencimientoMinimo(true, $hoy)))
                ->orWhere(fn (Builder $otros) => $otros
                    ->whereIn('producto_id', $tipos['otros'])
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

    /**
     * Las unidades del producto que hay pero ya no se venden por vida útil
     * (HU-04.7, criterio 5): lotes disponibles o vencidos, con unidades, que
     * no alcanzan el vencimiento mínimo. Se cuentan con su propio predicado y
     * no restando las vendibles de un total: dentro de una transacción ese
     * total sería una foto vieja y contaría como vencido lo que otra caja
     * acaba de vender.
     */
    public function unidadesFueraDeVenta(int $productoId, DateTimeInterface $hoy): int
    {
        $esMedicamento = $this->catalogo->noFarmaceuticos([$productoId]) === [];

        return (int) Lote::query()
            ->where('producto_id', $productoId)
            ->whereIn('estado', [EstadoLote::Disponible, EstadoLote::Vencido])
            ->where('cantidad_actual', '>', 0)
            ->where('fecha_vencimiento', '<', $this->vencimientoMinimo($esMedicamento, $hoy))
            ->sum('cantidad_actual');
    }

    /**
     * El último día en que un lote que vence ese día se puede vender: el corte
     * de vida útil (HU-04.7). Es la misma frontera que alcanza(), vista desde
     * el lote: alcanza el día D si y solo si D <= este día. Las alertas de
     * vencimiento se cuentan desde aquí, no desde el vencimiento.
     */
    public function ultimoDiaDeVenta(bool $esMedicamento, DateTimeInterface $vence): string
    {
        $dias = $this->motor->diasMinimosDeVidaUtil($esMedicamento);

        return (new DateTimeImmutable($vence->format('Y-m-d')))->modify("-{$dias} days")->format('Y-m-d');
    }

    /** La fecha de vencimiento más temprana que se puede vender o recibir en el día dado. */
    public function vencimientoMinimo(bool $esMedicamento, DateTimeInterface $hoy): string
    {
        $dias = $this->motor->diasMinimosDeVidaUtil($esMedicamento);

        return (new DateTimeImmutable(Lote::dia($hoy)))->modify("+{$dias} days")->format('Y-m-d');
    }
}
