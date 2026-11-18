<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Consultas\ProductosDelPanel;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Los productos de la droguería, para buscar uno y abrir su ficha (HU-04.4). */
final class ListaProductos extends Component
{
    #[Url(as: 'q')]
    public string $buscar = '';

    #[Url(as: 'sobre-maximo')]
    public bool $sobreElMaximo = false;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('productos.ver'), 403);
    }

    public function render(ProductosDelPanel $productos): View
    {
        return view('catalogo::livewire.lista-productos', ['productos' => $productos->buscar($this->buscar, $this->sobreElMaximo)])
            ->layout('components.layouts.panel', ['titulo' => 'Productos']);
    }
}
