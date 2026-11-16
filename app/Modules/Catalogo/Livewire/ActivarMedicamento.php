<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Actions\ActivarProductoDesdeMaestro;
use App\Modules\Catalogo\Consultas\BuscarEnMaestro;
use App\Modules\Catalogo\Consultas\ProductosDeMaestros;
use App\Modules\Catalogo\Exceptions\ActivacionRechazada;
use App\Modules\Shared\Valores\Pesos;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * El administrador busca un medicamento en el maestro y lo activa con su
 * precio (HU-04.1). Junto a cada resultado, el principio activo y la
 * concentración: el buscador tolera errores, y «olsartan» también encuentra
 * OLMESARTAN, que es otro medicamento.
 */
final class ActivarMedicamento extends Component
{
    public string $buscar = '';

    #[Locked]
    public ?int $elegido = null;

    public string $precio = '';

    #[Locked]
    public ?string $activado = null;

    /**
     * En cada petición, también en cada acción de Livewire (otra petición, que
     * no pasa por la ruta): no se confía solo en los middlewares persistentes.
     */
    public function boot(): void
    {
        abort_unless(auth()->user()?->can('productos.crear') && auth()->user()?->can('precios.editar'), 403);
    }

    public function updatedBuscar(): void
    {
        $this->reset('elegido', 'precio');
        $this->resetErrorBag();
    }

    public function elegir(int $maestroId): void
    {
        $this->activado = null;
        $this->elegido = $maestroId;
        $this->reset('precio');
        $this->resetErrorBag();
    }

    public function activar(ActivarProductoDesdeMaestro $activar): void
    {
        if ($this->elegido === null) {
            return;
        }

        try {
            $producto = $activar->handle($this->elegido, $this->precio, (int) auth()->id());
        } catch (ActivacionRechazada $rechazo) {
            $this->addError($rechazo->campo, $rechazo->getMessage());

            return;
        }

        $this->activado = "Activado: {$producto->nombre}, a ".Pesos::desde($producto->precio)->paraLeer().'.';
        $this->reset('elegido', 'precio');
    }

    public function render(BuscarEnMaestro $buscador, ProductosDeMaestros $productos): View
    {
        $resultados = trim($this->buscar) === '' ? collect() : $buscador->buscar($this->buscar);

        return view('catalogo::livewire.activar-medicamento', [
            'resultados' => $resultados,
            'activos' => $productos->activos($resultados->pluck('id')->all()),
            // El elegido siempre está entre los resultados: cambiar la búsqueda lo olvida.
            'maestro' => $this->elegido === null ? null : $resultados->firstWhere('id', $this->elegido),
        ])->layout('components.layouts.panel', ['titulo' => 'Activar un medicamento']);
    }
}
