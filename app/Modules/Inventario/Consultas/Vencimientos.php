<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Dispensacion\MotorReglasDispensacion;
use App\Modules\Inventario\Data\LoteEnRiesgo;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Shared\Valores\Pesos;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Lo que va a salir de la venta por vida útil y lo que ya salió (HU-04.7,
 * RF04-07, RF04-08).
 *
 * - Todo se cuenta desde el corte de vida útil (`LotesVendibles::ultimoDiaDeVenta`),
 *   no desde el vencimiento: la alerta «30 días» de un medicamento llega 30
 *   días antes del último día en que se puede vender, no el último día.
 * - Solo lotes disponibles o vencidos con unidades. Un lote bloqueado ya está
 *   fuera de la venta por otra razón (una alerta sanitaria) y tiene su propio
 *   camino.
 * - El valor es a costo de compra: lo que la droguería pierde.
 */
final class Vencimientos
{
    public const ALERTA_DIAS = 90;

    public function __construct(
        private readonly LotesVendibles $vendibles,
        private readonly ConsultaCatalogo $catalogo,
        private readonly MotorReglasDispensacion $motor,
    ) {}

    /**
     * Los que todavía se venden y salen de la venta dentro de `dias` días, el
     * de más valor primero.
     *
     * @return list<LoteEnRiesgo>
     */
    public function porSalirDeLaVenta(DateTimeInterface $hoy, int $dias = self::ALERTA_DIAS): array
    {
        return $this->resumen($hoy, $dias)['porSalir'];
    }

    /**
     * Los que ya salieron de la venta por vida útil y todavía tienen unidades:
     * van a baja (o, más adelante, a devolución). El de más valor primero.
     *
     * @return list<LoteEnRiesgo>
     */
    public function fueraDeLaVenta(DateTimeInterface $hoy): array
    {
        return $this->resumen($hoy, 0)['fuera'];
    }

    /**
     * Las dos listas con una sola lectura de los lotes (la pantalla y el tablero
     * muestran las dos).
     *
     * @return array{porSalir: list<LoteEnRiesgo>, fuera: list<LoteEnRiesgo>}
     */
    public function resumen(DateTimeInterface $hoy, int $dias = self::ALERTA_DIAS): array
    {
        $lotes = $this->conUnidades($hoy, $dias);

        return [
            'porSalir' => $this->porValor(array_filter($lotes, fn (LoteEnRiesgo $l): bool => $l->diasParaSalir >= 0 && $l->diasParaSalir <= $dias)),
            'fuera' => $this->porValor(array_filter($lotes, fn (LoteEnRiesgo $l): bool => $l->diasParaSalir < 0)),
        ];
    }

    /**
     * Los lotes con unidades cuyo corte cae, a más tardar, `dias` días después de hoy.
     *
     * @return list<LoteEnRiesgo>
     */
    private function conUnidades(DateTimeInterface $hoy, int $dias): array
    {
        $dia = new DateTimeImmutable(Lote::dia($hoy));
        // El corte más tardío posible es el vencimiento menos la vida útil más corta.
        $hasta = $dia->modify('+'.($dias + max($this->motor->diasMinimosDeVidaUtil(true), $this->motor->diasMinimosDeVidaUtil(false))).' days');

        $lotes = Lote::query()
            ->whereIn('estado', [EstadoLote::Disponible, EstadoLote::Vencido])
            ->where('cantidad_actual', '>', 0)
            ->where('fecha_vencimiento', '<=', $hasta->format('Y-m-d'))
            ->orderBy('id')
            ->get();

        $productoIds = array_values(array_unique($lotes->pluck('producto_id')->all()));
        $noFarmaceuticos = array_flip($this->catalogo->noFarmaceuticos($productoIds));
        $productos = [];
        foreach ($productoIds as $id) {
            $productos[$id] = $this->catalogo->producto($id);
        }

        $resultado = [];
        foreach ($lotes as $lote) {
            $producto = $productos[$lote->producto_id];
            // Un producto que el catálogo no conoce se trata como medicamento (LotesVendibles).
            $ultimo = new DateTimeImmutable($this->vendibles->ultimoDiaDeVenta(! isset($noFarmaceuticos[$lote->producto_id]), $lote->fecha_vencimiento));
            $resultado[] = new LoteEnRiesgo(
                lote: $lote,
                productoNombre: $producto?->nombre ?? "Producto retirado del catálogo (#{$lote->producto_id})",
                // La misma regla que la baja: un producto borrado se puede dar de baja; control especial, no (M16).
                esControlEspecial: $producto?->condicionVenta->esControlEspecial() ?? false,
                ultimoDiaDeVenta: $ultimo,
                diasParaSalir: (int) $dia->diff($ultimo)->format('%r%a'),
                valor: Pesos::deCentavos(Pesos::desde($lote->costo_unitario)->centavos * $lote->cantidad_actual),
            );
        }

        return $resultado;
    }

    /**
     * @param  array<LoteEnRiesgo>  $lotes
     * @return list<LoteEnRiesgo>
     */
    private function porValor(array $lotes): array
    {
        usort($lotes, fn (LoteEnRiesgo $a, LoteEnRiesgo $b): int => [$b->valor->centavos, $a->ultimoDiaDeVenta, $a->lote->id] <=> [$a->valor->centavos, $b->ultimoDiaDeVenta, $b->lote->id]);

        return $lotes;
    }
}
