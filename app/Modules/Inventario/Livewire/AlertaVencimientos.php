<?php

namespace App\Modules\Inventario\Livewire;

use App\Modules\Inventario\Consultas\Vencimientos;
use App\Modules\Inventario\Data\LoteEnRiesgo;
use App\Modules\Shared\Valores\Pesos;
use Illuminate\View\View;
use Livewire\Component;

/**
 * La tarjeta del tablero (HU-04.7, criterio 4): lo que sale de la venta en los
 * próximos 30 días, el de más valor primero, y cuántos lotes ya salieron y
 * esperan la baja.
 */
final class AlertaVencimientos extends Component
{
    private const MOSTRAR = 5;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('inventario.ver'), 403);
    }

    public function render(Vencimientos $vencimientos): View
    {
        ['porSalir' => $pronto, 'fuera' => $fuera] = $vencimientos->resumen(now()->toDateTimeImmutable(), 30);

        return view('inventario::livewire.alerta-vencimientos', [
            'pronto' => array_slice($pronto, 0, self::MOSTRAR),
            'cuantosPronto' => count($pronto),
            'valorPronto' => Pesos::deCentavos(array_sum(array_map(fn (LoteEnRiesgo $l): int => $l->valor->centavos, $pronto)))->paraLeer(),
            'cuantosFuera' => count($fuera),
        ]);
    }
}
