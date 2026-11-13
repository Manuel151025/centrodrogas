<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Consultas\ColaPorClasificar as Cola;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * La cola del regente (HU-03.2): medicamentos del maestro por clasificar,
 * primero los que la droguería ya activó, con búsqueda.
 */
final class ColaPorClasificar extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    #[Url(as: 'todos', except: false)]
    public bool $incluirClasificados = false;

    /**
     * En cada petición, también en cada acción de Livewire (otra petición, que
     * no pasa por la ruta): no se confía solo en los middlewares persistentes.
     */
    public function boot(): void
    {
        abort_unless(auth()->user()?->can('maestro.clasificar'), 403);
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    public function updatedIncluirClasificados(): void
    {
        $this->resetPage();
    }

    public function render(Cola $cola): View
    {
        return view('catalogo::livewire.cola-por-clasificar', [
            'activados' => $cola->activados($this->buscar, ! $this->incluirClasificados),
            'maestros' => $cola->resto($this->buscar, ! $this->incluirClasificados, $this->getPage()),
        ])->layout('components.layouts.panel', ['titulo' => 'Medicamentos por clasificar']);
    }
}
