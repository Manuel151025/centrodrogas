<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Actions\CambiarPrecio;
use App\Modules\Catalogo\Actions\PublicarProducto;
use App\Modules\Catalogo\Actions\RetirarProducto;
use App\Modules\Catalogo\Consultas\DatosParaElMotor;
use App\Modules\Catalogo\Consultas\ProductosDelPanel;
use App\Modules\Catalogo\Exceptions\PrecioRechazado;
use App\Modules\Catalogo\Exceptions\PublicacionRechazada;
use App\Modules\Catalogo\Exceptions\RetiroRechazado;
use App\Modules\Dispensacion\Contracts\Vitrina;
use App\Modules\Dispensacion\MotorReglasDispensacion;
use App\Support\Auditoria\HistorialDeAuditoria;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * La ficha de un producto en el panel (HU-04.4): lo que es, su precio y el
 * histórico de cambios de precio (la bitácora, RF04-12). El texto de un
 * medicamento sale del maestro y aquí no se edita (R04). Cambiar el precio es
 * del administrador; la acción lo vuelve a exigir a quien firma.
 *
 * También qué muestra en la tienda (HU-04.5): publicarlo y destacarlo lo
 * deciden las reglas del motor, en la acción. Y retirarlo del catálogo
 * (HU-04.9): solo si no le quedan unidades que se puedan vender.
 */
final class FichaProducto extends Component
{
    #[Locked]
    public int $productoId;

    #[Locked]
    public int $version = 0;

    public string $precio = '';

    public string $precioAnterior = '';

    public bool $publicado = false;

    public bool $destacable = false;

    /** Lo guardado, para decir qué cambió. */
    #[Locked]
    public bool $publicadoGuardado = false;

    #[Locked]
    public ?string $aviso = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('productos.ver'), 403);
    }

    public function mount(ProductosDelPanel $productos, int $producto): void
    {
        $this->productoId = $producto;
        $this->cargarPrecio($productos);
        $this->cargarTienda($productos);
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
                $this->cargarPrecio($productos);
                $this->addError('version', $rechazo->getMessage()." Usted había escrito $ {$escrito}.");

                return;
            }
            $this->addError($rechazo->campo, $rechazo->getMessage());

            return;
        }

        $this->aviso = $producto->version === $this->version ? 'No había cambios que guardar.' : 'Precio guardado.';
        $this->cargarPrecio($productos);
    }

    public function publicar(PublicarProducto $publicar, ProductosDelPanel $productos): void
    {
        $this->aviso = null;
        $this->resetErrorBag();

        try {
            $producto = $publicar->handle($this->productoId, $this->version, $this->publicado, $this->destacable, (int) auth()->id());
        } catch (PublicacionRechazada $rechazo) {
            // Lo negado vuelve a como estaba guardado: la pantalla no muestra lo que no quedó.
            $this->cargarTienda($productos);
            $this->addError($rechazo->campo, $rechazo->getMessage());

            return;
        }

        $this->aviso = match (true) {
            $producto->version === $this->version => 'No había cambios que guardar.',
            $producto->publicado !== $this->publicadoGuardado => $producto->publicado ? 'Publicado en la tienda.' : 'Retirado de la tienda.',
            default => $producto->destacable ? 'Destacado en la tienda.' : 'Ya no está destacado.',
        };
        $this->cargarTienda($productos);
    }

    public function retirar(RetirarProducto $retirar, ProductosDelPanel $productos): void
    {
        $this->aviso = null;
        $this->resetErrorBag();
        $producto = $productos->uno($this->productoId);
        if ($producto === null) {
            // Ya lo retiró alguien (otra pestaña, un doble clic): no es un error.
            session()->flash('aviso', 'Ese producto ya se había retirado del catálogo.');
            $this->redirectRoute('panel.productos.lista');

            return;
        }
        $nombre = $producto->maestro?->nombre_comercial ?? $producto->nombre;

        try {
            $retirar->handle($this->productoId, $this->version, (int) auth()->id(), now()->toDateTimeImmutable());
        } catch (RetiroRechazado|AuthorizationException $rechazo) {
            if ($rechazo instanceof RetiroRechazado && $rechazo->conflicto) {
                // Se carga lo actual, como al guardar el precio o publicar: el siguiente intento ya no choca.
                $this->cargarPrecio($productos);
                $this->cargarTienda($productos);
            }
            $this->addError('retiro', $rechazo->getMessage());

            return;
        }

        session()->flash('aviso', "«{$nombre}» se retiró del catálogo. Ya no se vende ni aparece en la tienda.");
        $this->redirectRoute('panel.productos.lista');
    }

    public function render(ProductosDelPanel $productos, HistorialDeAuditoria $historial, MotorReglasDispensacion $motor): View
    {
        $producto = $productos->uno($this->productoId) ?? abort(404);
        $datos = DatosParaElMotor::de($producto, $producto->maestro);

        return view('catalogo::livewire.ficha-producto', [
            'producto' => $producto,
            'puedeCambiarPrecio' => auth()->user()->can('precios.editar'),
            'puedePublicar' => auth()->user()->can('productos.editar'),
            // La casilla de destacar sale si el motor lo permite (R03), no por ser medicamento.
            'sePuedeDestacar' => $motor->puedeExhibirseEn($datos, Vitrina::Destacados)->permitido,
            // Defensa: algo marcado como publicado que el motor ya no deja publicar.
            'publicadoSinPoder' => $producto->publicado && ! $motor->puedePublicarse($datos)->permitido,
            'historial' => $historial->de('producto', $producto->id, ['producto.precio_cambiado', 'producto.activado', 'producto.reactivado', 'producto.creado', 'producto.publicacion_cambiada', 'producto.retirado_de_la_tienda', 'producto.retirado']),
        ])->layout('components.layouts.panel', ['titulo' => $producto->maestro?->nombre_comercial ?? $producto->nombre]);
    }

    /** Lo de la tienda y la versión; no toca un precio escrito sin guardar. */
    private function cargarTienda(ProductosDelPanel $productos): void
    {
        $producto = $productos->uno($this->productoId) ?? abort(404);
        $this->version = $producto->version;
        $this->publicado = $this->publicadoGuardado = $producto->publicado;
        $this->destacable = $producto->destacable;
    }

    /** El precio y la versión; no toca una casilla de la tienda cambiada sin guardar. */
    private function cargarPrecio(ProductosDelPanel $productos): void
    {
        $producto = $productos->uno($this->productoId) ?? abort(404);
        $this->version = $producto->version;
        $this->precio = str_replace('.', ',', (string) $producto->precio);
        // Un medicamento no lleva precio anterior (R03): si quedó uno de antes, guardar lo limpia.
        $this->precioAnterior = $producto->precio_anterior === null || $producto->esMedicamento() ? '' : str_replace('.', ',', (string) $producto->precio_anterior);
    }
}
