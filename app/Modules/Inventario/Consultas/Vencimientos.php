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
 * - Lo de un producto retirado del catálogo (HU-04.9) está fuera de la venta
 *   sea cual sea su fecha, con su nombre real y su regla de control especial
 *   (`ConsultaCatalogo::retirados`): el regente tiene que saber qué caja
 *   sacar del estante, y lo de control especial no se da de baja aquí.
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
            'porSalir' => $this->porValor(array_filter($lotes, fn (LoteEnRiesgo $l): bool => ! $l->retirado && $l->diasParaSalir >= 0 && $l->diasParaSalir <= $dias)),
            'fuera' => $this->porValor(array_filter($lotes, fn (LoteEnRiesgo $l): bool => $l->retirado || $l->diasParaSalir < 0)),
        ];
    }

    /**
     * Los lotes con unidades cuyo corte cae, a más tardar, `dias` días después
     * de hoy, y todos los de productos retirados del catálogo, que ya no se
     * venden sea cual sea su fecha (HU-04.9).
     *
     * @return list<LoteEnRiesgo>
     */
    private function conUnidades(DateTimeInterface $hoy, int $dias): array
    {
        $dia = new DateTimeImmutable(Lote::dia($hoy));
        // El corte más tardío posible es el vencimiento menos la vida útil más corta.
        $hasta = $dia->modify('+'.($dias + max($this->motor->diasMinimosDeVidaUtil(true), $this->motor->diasMinimosDeVidaUtil(false))).' days');

        $conUnidades = fn () => Lote::query()->whereIn('estado', [EstadoLote::Disponible, EstadoLote::Vencido])->where('cantidad_actual', '>', 0);
        $retirados = $this->catalogo->retirados();

        // Por fecha (usa el índice del vencimiento) y, aparte, todo lo de los retirados, que suelen ser pocos.
        $lotes = $conUnidades()->where('fecha_vencimiento', '<=', $hasta->format('Y-m-d'))->get();
        if ($retirados !== []) {
            $lotes = $lotes->merge($conUnidades()->whereIn('producto_id', array_keys($retirados))->where('fecha_vencimiento', '>', $hasta->format('Y-m-d'))->get());
        }
        $lotes = $lotes->sortBy('id')->values();

        $vigentes = array_values(array_diff(array_unique($lotes->pluck('producto_id')->all()), array_keys($retirados)));
        $noFarmaceuticos = array_flip($this->catalogo->noFarmaceuticos($vigentes));
        $productos = $this->catalogo->productos($vigentes);

        $resultado = [];
        foreach ($lotes as $lote) {
            $producto = $productos[$lote->producto_id] ?? null;
            $retirado = $retirados[$lote->producto_id] ?? null;
            $esMedicamento = $retirado?->esMedicamento ?? ! isset($noFarmaceuticos[$lote->producto_id]);
            $ultimo = new DateTimeImmutable($this->vendibles->ultimoDiaDeVenta($esMedicamento, $lote->fecha_vencimiento));
            $resultado[] = new LoteEnRiesgo(
                lote: $lote,
                productoNombre: match (true) {
                    $producto !== null => $producto->nombre,
                    $retirado !== null => $retirado->nombre,
                    default => "Producto #{$lote->producto_id}, que el catálogo no reconoce",
                },
                retirado: $retirado !== null,
                retiradoEl: $retirado?->retiradoEl,
                // La misma regla que la baja: control especial no se da de baja aquí (M16); un producto
                // que el catálogo no reconoce, tampoco (en la duda, la regla más estricta).
                esControlEspecial: $producto?->condicionVenta->esControlEspecial() ?? $retirado?->esControlEspecial ?? true,
                ultimoDiaDeVenta: $ultimo,
                diasParaSalir: (int) $dia->diff($ultimo)->format('%r%a'),
                valor: $lote->costo_unitario === null ? Pesos::deCentavos(0) : Pesos::deCentavos(Pesos::desde($lote->costo_unitario)->centavos * $lote->cantidad_actual),
                sinCosto: $lote->costo_unitario === null,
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
        // Lo que no tiene costo (inventario inicial, HU-05.7) va primero, por su último día de venta: si fuera
        // de último, con valor cero, el tablero no lo mostraría nunca. Después, el de más valor.
        usort($lotes, fn (LoteEnRiesgo $a, LoteEnRiesgo $b): int => [(int) $b->sinCosto, $b->valor->centavos, $a->ultimoDiaDeVenta, $a->lote->id] <=> [(int) $a->sinCosto, $a->valor->centavos, $b->ultimoDiaDeVenta, $b->lote->id]);

        return $lotes;
    }
}
