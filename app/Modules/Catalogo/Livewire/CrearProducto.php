<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Actions\CrearProductoNoFarmaceutico;
use App\Modules\Catalogo\Consultas\CategoriasParaProductos;
use App\Modules\Catalogo\Data\NuevoProductoNoFarmaceutico;
use App\Modules\Catalogo\Exceptions\ProductoRechazado;
use App\Modules\Shared\Valores\Pesos;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * El administrador crea un producto no farmacéutico (HU-04.2). No tiene campo
 * para enlazar el maestro: un medicamento se activa en otra pantalla.
 *
 * Si el producto se parece a medicamentos, la acción lo detiene y aquí se
 * muestran con la casilla para confirmar que no es ninguno. Lo que se confirma
 * son ESOS medicamentos: `parecidos` es #[Locked] (el navegador no lo
 * escribe) y la acción vuelve a calcularlos y exige que estén todos entre los
 * confirmados. Marcar la casilla y cambiar el nombre en el mismo envío, o
 * marcarla desde la consola sin aviso previo, no crea nada: vuelve a avisar.
 */
final class CrearProducto extends Component
{
    public string $nombre = '';

    public string $marca = '';

    public string $presentacion = '';

    public ?int $categoria = null;

    public string $precio = '';

    public bool $permiteDomicilio = true;

    public bool $noEsMedicamento = false;

    /** @var list<array{cum: string, nombre: string, principio_activo: string}> los que se le mostraron */
    #[Locked]
    public array $parecidos = [];

    #[Locked]
    public ?string $creado = null;

    /** En cada petición, también en cada acción de Livewire. */
    public function boot(): void
    {
        abort_unless(auth()->user()?->can('productos.crear') && auth()->user()?->can('precios.editar'), 403);
    }

    public function crear(CrearProductoNoFarmaceutico $crear): void
    {
        $this->creado = null;
        $this->resetErrorBag();

        try {
            $producto = $crear->handle(
                new NuevoProductoNoFarmaceutico($this->nombre, $this->marca, $this->presentacion, $this->categoria, $this->precio, $this->permiteDomicilio),
                (int) auth()->id(),
                $this->noEsMedicamento ? array_column($this->parecidos, 'cum') : [],
            );
        } catch (ProductoRechazado $rechazo) {
            // Un aviso nuevo pide una confirmación nueva; otro error (el
            // precio, la categoría) deja el aviso y la casilla como estaban.
            if ($rechazo->parecidos !== []) {
                $this->parecidos = $rechazo->parecidos;
                $this->noEsMedicamento = false;
            }
            $this->addError($rechazo->campo, $rechazo->getMessage());

            return;
        }

        $this->creado = "Creado: {$producto->nombre}, a ".Pesos::desde($producto->precio)->paraLeer().'. Queda sin publicar.';
        $this->reset('nombre', 'marca', 'presentacion', 'precio', 'permiteDomicilio', 'noEsMedicamento', 'parecidos');
    }

    public function render(CategoriasParaProductos $categorias): View
    {
        return view('catalogo::livewire.crear-producto', ['categorias' => $categorias->todas()])
            ->layout('components.layouts.panel', ['titulo' => 'Nuevo producto']);
    }
}
