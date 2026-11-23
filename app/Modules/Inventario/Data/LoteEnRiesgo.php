<?php

namespace App\Modules\Inventario\Data;

use App\Modules\Inventario\Models\Lote;
use App\Modules\Shared\Valores\Pesos;
use DateTimeImmutable;

/**
 * Un lote visto por su vida útil (HU-04.7): hasta qué día se puede vender,
 * cuántos días le quedan (negativo si ya salió de la venta) y cuánto vale lo
 * que queda, a costo de compra (decisión del regente). `retirado`: el
 * producto ya no está en el catálogo (HU-04.9): el lote está fuera de la venta
 * sea cual sea su fecha.
 */
final readonly class LoteEnRiesgo
{
    public function __construct(
        public Lote $lote,
        public string $productoNombre,
        public bool $retirado,
        public ?DateTimeImmutable $retiradoEl,
        public bool $esControlEspecial,
        public DateTimeImmutable $ultimoDiaDeVenta,
        public int $diasParaSalir,
        public Pesos $valor,
        /** Un lote del inventario inicial cuyo costo no se sabía (HU-05.7): su valor cuenta como cero. */
        public bool $sinCosto = false,
    ) {}

    public function valorParaLeer(): string
    {
        return $this->sinCosto ? 'sin costo' : $this->valor->paraLeer();
    }

    /**
     * El total a costo de unos lotes, diciendo cuántos no tienen costo: «$ 120.000 a costo» o
     * «$ 120.000 a costo y 3 sin costo».
     *
     * @param  list<self>  $lotes
     */
    public static function totalParaLeer(array $lotes): string
    {
        $total = Pesos::deCentavos(array_sum(array_map(fn (self $l): int => $l->valor->centavos, $lotes)))->paraLeer().' a costo';
        $sinCosto = count(array_filter($lotes, fn (self $l): bool => $l->sinCosto));

        return $sinCosto === 0 ? $total : $total.' y '.$sinCosto.' sin costo';
    }

    /** El tramo de la alerta (RF04-08): 30, 60 o 90 días antes del corte. */
    public function tramo(): int
    {
        return match (true) {
            $this->diasParaSalir <= 30 => 30,
            $this->diasParaSalir <= 60 => 60,
            default => 90,
        };
    }
}
