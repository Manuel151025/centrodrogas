<?php

namespace App\Modules\Inventario\Livewire;

use App\Modules\Inventario\Consultas\BajoMinimo as ConsultaBajoMinimo;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Los productos en su stock mínimo o por debajo, contando solo lo vendible
 * (HU-04.8, RF04-09). Con `limite`, es la tarjeta del tablero.
 */
final class BajoMinimo extends Component
{
    #[Locked]
    public ?int $limite = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('inventario.ver'), 403);
    }

    public function render(ConsultaBajoMinimo $bajoMinimo): View
    {
        $productos = $bajoMinimo->listar(now()->toDateTimeImmutable());
        $tarjeta = $this->limite !== null;

        $vista = view($tarjeta ? 'inventario::livewire.alerta-bajo-minimo' : 'inventario::livewire.bajo-minimo', [
            'productos' => $tarjeta ? array_slice($productos, 0, max(1, min($this->limite, 20))) : $productos,
            'total' => count($productos),
        ]);

        return $tarjeta ? $vista : $vista->layout('components.layouts.panel', ['titulo' => 'Bajo el mínimo']);
    }
}
