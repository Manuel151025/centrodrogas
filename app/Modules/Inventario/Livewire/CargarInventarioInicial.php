<?php

namespace App\Modules\Inventario\Livewire;

use App\Modules\Catalogo\Contracts\CodigosDeBarras;
use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Contracts\EstadoDeCodigo;
use App\Modules\Inventario\Actions\CerrarInventarioInicial;
use App\Modules\Inventario\Actions\RegistrarInventarioInicial;
use App\Modules\Inventario\Consultas\ActasDeInventarioInicial;
use App\Modules\Inventario\Data\InventarioDeEstantes;
use App\Modules\Inventario\Data\LineaDeInventarioInicial;
use App\Modules\Inventario\Exceptions\InventarioInicialRechazado;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * El inventario inicial (HU-05.7): el regente registra lo que hay en los
 * estantes, lote por lote, y firma el acta. Quien ve el inventario consulta
 * las actas (criterio 4). Delgado: la revisión y el acta son de
 * RegistrarInventarioInicial.
 *
 * El producto se elige con el lector de código de barras (un código que ya
 * conoce el catálogo) o por su nombre. La cámara del celular llega con
 * HU-05.6.
 */
final class CargarInventarioInicial extends Component
{
    public string $observaciones = '';

    /** @var list<array<string, mixed>> */
    public array $lineas = [];

    #[Locked]
    public string $clave = '';

    /** El acta que se muestra: la recién firmada, o una de la lista (?acta=…). */
    #[Locked]
    #[Url(as: 'acta')]
    public ?int $actaId = null;

    /** @return array<string, mixed> */
    public static function lineaVacia(): array
    {
        return ['buscar' => '', 'aviso' => '', 'productoId' => null, 'nombre' => '', 'numeroLote' => '', 'vencimiento' => '', 'cantidad' => '', 'costoUnitario' => ''];
    }

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('inventario.ver'), 403);
    }

    public function mount(): void
    {
        $this->nuevoFormulario();
    }

    public function agregarLinea(): void
    {
        $this->lineas[] = self::lineaVacia();
    }

    public function quitarLinea(int $i): void
    {
        unset($this->lineas[$i]);
        $this->lineas = array_values($this->lineas);
        // Los errores son por posición: después de quitar un renglón dirían otro lote.
        $this->resetErrorBag();
        if ($this->lineas === []) {
            $this->agregarLinea();
        }
    }

    /** El lector escribe el código y un Enter: si el catálogo ya conoce esa caja, se elige su producto. */
    public function escanear(int $i, CodigosDeBarras $codigos, ConsultaCatalogo $catalogo): void
    {
        if (! isset($this->lineas[$i])) {
            return;
        }
        $escrito = trim(self::texto($this->lineas[$i]['buscar'] ?? null));
        if (preg_match('/^[\d\s]+$/', $escrito) !== 1) {
            return;
        }

        $resultado = $codigos->buscar($escrito);
        if ($resultado->estado === EstadoDeCodigo::Producto) {
            $this->elegirProducto($i, (int) $resultado->producto?->id, $catalogo);

            return;
        }
        $this->lineas[$i] = [...$this->lineas[$i], 'buscar' => '', 'aviso' => $resultado->estado === EstadoDeCodigo::Desconocido
            ? "El código {$resultado->codigo} todavía no es de ningún producto: búsquelo por su nombre."
            : (string) $resultado->descripcion];
    }

    public function elegirProducto(int $i, int $productoId, ConsultaCatalogo $catalogo): void
    {
        $producto = $catalogo->producto($productoId);
        if ($producto === null || ! isset($this->lineas[$i])) {
            return;
        }
        $this->lineas[$i] = [...$this->lineas[$i], 'productoId' => $producto->id, 'nombre' => $producto->nombre, 'buscar' => '', 'aviso' => ''];
        $this->resetErrorBag("lineas.{$i}.productoId");
        $this->dispatch('producto-elegido', linea: $i);
    }

    public function cambiarProducto(int $i): void
    {
        if (isset($this->lineas[$i])) {
            $this->lineas[$i] = [...$this->lineas[$i], 'productoId' => null, 'nombre' => ''];
        }
    }

    public function registrar(RegistrarInventarioInicial $registrar): void
    {
        $this->resetErrorBag();
        $lineas = array_map(fn (mixed $l): LineaDeInventarioInicial => new LineaDeInventarioInicial(
            self::entero(is_array($l) ? ($l['productoId'] ?? null) : null),
            self::texto(is_array($l) ? ($l['numeroLote'] ?? null) : null),
            self::texto(is_array($l) ? ($l['vencimiento'] ?? null) : null),
            self::texto(is_array($l) ? ($l['cantidad'] ?? null) : null),
            self::texto(is_array($l) ? ($l['costoUnitario'] ?? null) : null),
        ), array_values($this->lineas));

        try {
            $acta = $registrar->handle(new InventarioDeEstantes($lineas, (int) auth()->id(), now()->toImmutable(), $this->observaciones, $this->clave));
        } catch (InventarioInicialRechazado $rechazo) {
            $this->addError($rechazo->linea === null ? $rechazo->campo : "lineas.{$rechazo->linea}.{$rechazo->campo}", $rechazo->getMessage());

            return;
        } catch (AuthorizationException $negado) {
            $this->addError('lineas', $negado->getMessage());

            return;
        }

        $this->actaId = $acta->id;
        $this->nuevoFormulario();
    }

    /** El regente cierra el inventario inicial cuando terminó de contar (ADR-16). */
    public function cerrar(CerrarInventarioInicial $cerrar): void
    {
        $this->resetErrorBag();
        try {
            $cerrar->handle((int) auth()->id(), now()->toImmutable());
        } catch (InventarioInicialRechazado $rechazo) {
            $this->addError('cierre', $rechazo->getMessage());
        } catch (AuthorizationException $negado) {
            $this->addError('cierre', $negado->getMessage());
        }
    }

    public function verActa(?int $actaId): void
    {
        $this->actaId = $actaId;
    }

    public function render(ConsultaCatalogo $catalogo, ActasDeInventarioInicial $actas): View
    {
        $cierre = $actas->cierre();
        $puedeRegistrar = $cierre === null && (bool) auth()->user()?->can('inventario.inventario_inicial');

        return view('inventario::livewire.cargar-inventario-inicial', [
            'puedeRegistrar' => $puedeRegistrar,
            'resultados' => $puedeRegistrar ? array_map(
                fn (mixed $l): array => self::entero(is_array($l) ? ($l['productoId'] ?? null) : null) === null
                    ? $catalogo->buscar(self::texto(is_array($l) ? ($l['buscar'] ?? null) : null), 8) : [],
                array_values($this->lineas),
            ) : [],
            'acta' => $this->actaId === null ? null : $actas->una($this->actaId),
            'recientes' => $actas->recientes(),
            'cierre' => $cierre,
        ])->layout('components.layouts.panel', ['titulo' => 'Inventario inicial']);
    }

    private function nuevoFormulario(): void
    {
        $this->reset('observaciones', 'lineas');
        $this->clave = (string) Str::uuid();
        $this->agregarLinea();
    }

    private static function texto(mixed $valor): string
    {
        return is_scalar($valor) ? (string) $valor : '';
    }

    private static function entero(mixed $valor): ?int
    {
        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }
}
