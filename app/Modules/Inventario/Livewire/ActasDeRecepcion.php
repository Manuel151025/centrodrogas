<?php

namespace App\Modules\Inventario\Livewire;

use App\Modules\Inventario\Consultas\ActasDeRecepcion as Actas;
use App\Modules\Inventario\Consultas\ProveedoresDelPanel;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Las actas de recepción, para volver a consultarlas: por ejemplo, para
 * devolver al proveedor lo rechazado (HU-04.3, decisión del propietario).
 * `acta` en la dirección muestra una; así se puede compartir el enlace.
 */
final class ActasDeRecepcion extends Component
{
    #[Url]
    public ?string $proveedor = null;

    #[Url]
    public ?string $desde = null;

    #[Url]
    public ?string $hasta = null;

    #[Url]
    public ?string $acta = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('inventario.ver'), 403);
    }

    public function ver(int $actaId): void
    {
        $this->acta = (string) $actaId;
    }

    public function volver(): void
    {
        $this->acta = null;
    }

    public function render(Actas $actas, ProveedoresDelPanel $proveedores): View
    {
        $id = is_numeric($this->acta) ? (int) $this->acta : null;

        return view('inventario::livewire.actas-de-recepcion', [
            'detalle' => $id === null ? null : $actas->una($id),
            'actas' => $actas->recientes(is_numeric($this->proveedor) ? (int) $this->proveedor : null, $this->desde, $this->hasta),
            'proveedores' => $proveedores->buscar(),
        ])->layout('components.layouts.panel', ['titulo' => 'Actas de recepción']);
    }
}
