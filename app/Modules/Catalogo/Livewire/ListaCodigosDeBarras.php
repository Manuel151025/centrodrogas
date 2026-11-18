<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Actions\QuitarCodigoDeBarras;
use App\Modules\Catalogo\Consultas\CodigosDelPanel;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Los códigos de barras aprendidos, para que el regente o el administrador
 * quiten uno mal asociado (HU-03.4). Quitar pide confirmar en la misma
 * pantalla; la acción vuelve a exigir el permiso a quien firma.
 */
final class ListaCodigosDeBarras extends Component
{
    public string $buscar = '';

    #[Locked]
    public ?int $confirmar = null;

    #[Locked]
    public ?string $aviso = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('maestro.clasificar') || auth()->user()?->can('productos.editar'), 403);
    }

    public function pedirConfirmacion(int $codigoId): void
    {
        $this->aviso = null;
        $this->confirmar = $codigoId;
    }

    public function cancelar(): void
    {
        $this->confirmar = null;
        $this->dispatch('codigo-resuelto');
    }

    public function quitar(QuitarCodigoDeBarras $quitar): void
    {
        if ($this->confirmar === null) {
            return;
        }

        $quitar->handle($this->confirmar, (int) auth()->id());
        $this->confirmar = null;
        $this->aviso = 'Código quitado. La próxima vez que se escanee, el sistema preguntará de qué producto es.';
        $this->dispatch('codigo-resuelto');
    }

    public function render(CodigosDelPanel $codigos): View
    {
        return view('catalogo::livewire.lista-codigos-de-barras', ['codigos' => $codigos->buscar($this->buscar)])
            ->layout('components.layouts.panel', ['titulo' => 'Códigos de barras']);
    }
}
