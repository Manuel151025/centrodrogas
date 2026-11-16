<?php

namespace App\Modules\Inventario\Livewire;

use App\Modules\Inventario\Actions\AutorizarProveedor;
use App\Modules\Inventario\Actions\GuardarProveedor;
use App\Modules\Inventario\Actions\RevocarAutorizacionProveedor;
use App\Modules\Inventario\Consultas\ProveedoresDelPanel;
use App\Modules\Inventario\Data\DatosProveedor;
use App\Modules\Inventario\Enums\FormatoListaProveedor;
use App\Modules\Inventario\Exceptions\ProveedorRechazado;
use App\Modules\Inventario\Models\Proveedor;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Crear o editar un proveedor, y autorizarlo (HU-04.3a). El administrador
 * edita los datos; el regente autoriza o revoca. Cada uno ve lo del otro sin
 * poder cambiarlo. Las acciones vuelven a exigir el permiso a quien firma.
 */
final class FichaProveedor extends Component
{
    #[Locked]
    public ?int $proveedorId = null;

    #[Locked]
    public int $version = 0;

    public string $nombre = '';

    public string $nit = '';

    public string $contacto = '';

    public string $telefono = '';

    public string $email = '';

    public string $formatoLista = 'ninguno';

    public string $diasEntrega = '';

    public bool $activo = true;

    public string $soporte = '';

    public string $vence = '';

    public string $motivo = '';

    #[Locked]
    public ?string $aviso = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('proveedores.gestionar') || auth()->user()?->can('proveedores.autorizar'), 403);
    }

    public function mount(ProveedoresDelPanel $proveedores, ?int $proveedor = null): void
    {
        if ($proveedor === null) {
            // Crear es solo del administrador; el regente llega a la ficha de uno que existe.
            abort_unless(auth()->user()->can('proveedores.gestionar'), 403);

            return;
        }

        $this->cargar($proveedores->uno($proveedor) ?? abort(404));
        $this->aviso = session('aviso');
    }

    public function guardar(GuardarProveedor $guardar): void
    {
        $this->aviso = null;
        $this->resetErrorBag();

        try {
            $proveedor = $guardar->handle(
                new DatosProveedor($this->nombre, $this->nit, $this->contacto, $this->telefono, $this->email, $this->formatoLista, $this->diasEntrega, $this->activo),
                (int) auth()->id(),
                $this->proveedorId,
                $this->proveedorId === null ? null : $this->version,
            );
        } catch (ProveedorRechazado $rechazo) {
            $this->rechazado($rechazo);

            return;
        }

        if ($this->proveedorId === null) {
            // A la ficha del nuevo: así la dirección es la suya y se puede recargar o compartir.
            session()->flash('aviso', 'Proveedor creado. El regente tiene que autorizarlo antes de recibirle mercancía.');
            $this->redirectRoute('panel.proveedores.ficha', ['proveedor' => $proveedor->id]);

            return;
        }

        $this->cargar($proveedor);
        $this->aviso = 'Cambios guardados.';
    }

    public function autorizar(AutorizarProveedor $autorizar): void
    {
        $this->aviso = null;
        $this->resetErrorBag();

        try {
            $proveedor = $autorizar->handle((int) $this->proveedorId, $this->version, $this->soporte, $this->vence, (int) auth()->id(), now()->toImmutable());
        } catch (ProveedorRechazado $rechazo) {
            $this->rechazado($rechazo);

            return;
        }

        $this->cargar($proveedor);
        $this->reset('soporte', 'vence');
        $this->aviso = 'Proveedor autorizado.';
    }

    public function revocar(RevocarAutorizacionProveedor $revocar): void
    {
        $this->aviso = null;
        $this->resetErrorBag();

        try {
            $proveedor = $revocar->handle((int) $this->proveedorId, $this->version, $this->motivo, (int) auth()->id());
        } catch (ProveedorRechazado $rechazo) {
            $this->rechazado($rechazo);

            return;
        }

        $this->cargar($proveedor);
        $this->reset('motivo');
        $this->aviso = 'Autorización revocada: la recepción ya no lo ofrece.';
    }

    public function render(ProveedoresDelPanel $proveedores): View
    {
        $proveedor = $this->proveedorId === null ? null : $proveedores->uno($this->proveedorId);

        return view('inventario::livewire.ficha-proveedor', [
            'proveedor' => $proveedor,
            'formatos' => FormatoListaProveedor::cases(),
            'puedeEditar' => auth()->user()->can('proveedores.gestionar'),
            'puedeAutorizar' => auth()->user()->can('proveedores.autorizar'),
            'hoy' => now()->toImmutable(),
        ])->layout('components.layouts.panel', ['titulo' => $proveedor?->nombre ?? 'Nuevo proveedor']);
    }

    private function cargar(Proveedor $proveedor): void
    {
        $this->proveedorId = $proveedor->id;
        $this->version = $proveedor->version;
        $this->nombre = $proveedor->nombre;
        $this->nit = $proveedor->nit;
        $this->contacto = (string) $proveedor->contacto;
        $this->telefono = (string) $proveedor->telefono;
        $this->email = (string) $proveedor->email;
        $this->formatoLista = $proveedor->formato_lista->value;
        $this->diasEntrega = $proveedor->dias_entrega === null ? '' : (string) $proveedor->dias_entrega;
        $this->activo = $proveedor->activo;
    }

    private function rechazado(ProveedorRechazado $rechazo): void
    {
        if ($rechazo->campo === 'version') {
            // Otro guardó antes: se muestra lo que hay ahora, y se avisa.
            $actual = app(ProveedoresDelPanel::class)->uno((int) $this->proveedorId);
            if ($actual !== null) {
                $this->cargar($actual);
            }
        }

        $this->addError($rechazo->campo, $rechazo->getMessage());
    }
}
