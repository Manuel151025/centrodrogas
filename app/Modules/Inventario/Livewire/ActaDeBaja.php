<?php

namespace App\Modules\Inventario\Livewire;

use App\Modules\Inventario\Consultas\ActasDeBaja;
use App\Modules\Inventario\Models\ActaBajaItem;
use App\Modules\Shared\Valores\Pesos;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Un acta de baja por vencimiento, para leerla o imprimirla (HU-04.7). */
final class ActaDeBaja extends Component
{
    #[Locked]
    public int $actaId;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('inventario.ver'), 403);
    }

    public function mount(ActasDeBaja $actas, int $acta): void
    {
        abort_if($actas->una($acta) === null, 404);
        $this->actaId = $acta;
    }

    public function render(ActasDeBaja $actas): View
    {
        $acta = $actas->una($this->actaId) ?? abort(404);
        // Un lote del inventario inicial cuyo costo no se sabía (HU-05.7) cuenta como cero y dice «sin costo».
        $valor = fn (ActaBajaItem $item): int => $item->costo_unitario === null ? 0 : Pesos::desde($item->costo_unitario)->centavos * $item->cantidad;

        return view('inventario::livewire.acta-de-baja', [
            'acta' => $acta,
            'costo' => fn (ActaBajaItem $item): string => $item->costo_unitario === null ? 'sin costo' : Pesos::desde($item->costo_unitario)->paraLeer(),
            'valor' => fn (ActaBajaItem $item): string => $item->costo_unitario === null ? 'sin costo' : Pesos::deCentavos($valor($item))->paraLeer(),
            'unidades' => $acta->items->sum('cantidad'),
            'total' => Pesos::deCentavos($acta->items->sum($valor))->paraLeer(),
        ])->layout('components.layouts.panel', ['titulo' => "Acta de baja n.º {$acta->id}"]);
    }
}
