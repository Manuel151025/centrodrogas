<?php

namespace App\Modules\Inventario\Livewire;

use App\Modules\Inventario\Consultas\ProveedoresDelPanel;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Los proveedores, con su estado de autorización (HU-04.3a). La ven quien los
 * gestiona (administrador) y quien los autoriza (regente).
 */
final class ListaProveedores extends Component
{
    public string $buscar = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('proveedores.gestionar') || auth()->user()?->can('proveedores.autorizar'), 403);
    }

    public function render(ProveedoresDelPanel $proveedores): View
    {
        return view('inventario::livewire.lista-proveedores', [
            'proveedores' => $proveedores->buscar($this->buscar),
            'hoy' => now()->toImmutable(),
            'puedeCrear' => auth()->user()->can('proveedores.gestionar'),
        ])->layout('components.layouts.panel', ['titulo' => 'Proveedores']);
    }
}
