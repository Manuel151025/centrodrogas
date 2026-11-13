<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Actions\AgregarPrincipioControlEspecial;
use App\Modules\Catalogo\Actions\QuitarPrincipioControlEspecial;
use App\Modules\Catalogo\Consultas\ListaDeControlEspecial;
use App\Modules\Catalogo\Exceptions\ClasificacionRechazada;
use Illuminate\View\View;
use Livewire\Component;

/**
 * La lista de principios activos de control especial que mantiene el regente
 * (HU-03.2, decisión del propietario): el INVIMA no los marca.
 */
final class ListaControlEspecial extends Component
{
    public string $nuevo = '';

    /**
     * En cada petición, también en cada acción de Livewire (otra petición, que
     * no pasa por la ruta): no se confía solo en los middlewares persistentes.
     */
    public function boot(): void
    {
        abort_unless(auth()->user()?->can('maestro.clasificar'), 403);
    }

    public function agregar(AgregarPrincipioControlEspecial $agregar): void
    {
        try {
            $agregar->handle($this->nuevo, (int) auth()->id());
            $this->reset('nuevo');
        } catch (ClasificacionRechazada $rechazo) {
            $this->addError($rechazo->campo, $rechazo->getMessage());
        }
    }

    public function quitar(int $principioId, QuitarPrincipioControlEspecial $quitar): void
    {
        $quitar->handle($principioId, (int) auth()->id());
    }

    public function render(ListaDeControlEspecial $lista): View
    {
        return view('catalogo::livewire.lista-control-especial', ['principios' => $lista->todos()])
            ->layout('components.layouts.panel', ['titulo' => 'Lista de control especial']);
    }
}
