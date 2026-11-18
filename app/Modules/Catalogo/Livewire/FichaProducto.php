<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Actions\CambiarPrecio;
use App\Modules\Catalogo\Consultas\ProductosDelPanel;
use App\Modules\Catalogo\Exceptions\PrecioRechazado;
use App\Support\Auditoria\HistorialDeAuditoria;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * La ficha de un producto en el panel (HU-04.4): lo que es, su precio y el
 * histórico de cambios de precio (la bitácora, RF04-12). El texto de un
 * medicamento sale del maestro y aquí no se edita (R04). Cambiar el precio es
 * del administrador; la acción lo vuelve a exigir a quien firma.
 */
final class FichaProducto extends Component
{
    #[Locked]
    public int $productoId;

    #[Locked]
    public int $version = 0;

    public string $precio = '';

    public string $precioAnterior = '';

    #[Locked]
    public ?string $aviso = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('productos.ver'), 403);
    }

    public function mount(ProductosDelPanel $productos, int $producto): void
    {
        $this->productoId = $producto;
        $this->cargar($productos);
    }

    public function guardar(CambiarPrecio $cambiar, ProductosDelPanel $productos): void
    {
        $this->aviso = null;
        $this->resetErrorBag();

        $escrito = $this->precio;

        try {
            $producto = $cambiar->handle($this->productoId, $this->version, $this->precio, $this->precioAnterior, (int) auth()->id());
        } catch (PrecioRechazado $rechazo) {
            if ($rechazo->campo === 'version') {
                // Se cargan los datos actuales: se le recuerda lo que había escrito.
                $this->cargar($productos);
                $this->addError('version', $rechazo->getMessage()." Usted había escrito $ {$escrito}.");

                return;
            }
            $this->addError($rechazo->campo, $rechazo->getMessage());

            return;
        }

        $this->aviso = $producto->version === $this->version ? 'No había cambios que guardar.' : 'Precio guardado.';
        $this->cargar($productos);
    }

    public function render(ProductosDelPanel $productos, HistorialDeAuditoria $historial): View
    {
        $producto = $productos->uno($this->productoId) ?? abort(404);

        return view('catalogo::livewire.ficha-producto', [
            'producto' => $producto,
            'puedeCambiarPrecio' => auth()->user()->can('precios.editar'),
            'historial' => $historial->de('producto', $producto->id, ['producto.precio_cambiado', 'producto.activado', 'producto.reactivado', 'producto.creado']),
        ])->layout('components.layouts.panel', ['titulo' => $producto->maestro?->nombre_comercial ?? $producto->nombre]);
    }

    private function cargar(ProductosDelPanel $productos): void
    {
        $producto = $productos->uno($this->productoId) ?? abort(404);
        $this->version = $producto->version;
        $this->precio = str_replace('.', ',', (string) $producto->precio);
        // Un medicamento no lleva precio anterior (R03): si quedó uno de antes, guardar lo limpia.
        $this->precioAnterior = $producto->precio_anterior === null || $producto->esMedicamento() ? '' : str_replace('.', ',', (string) $producto->precio_anterior);
    }
}
