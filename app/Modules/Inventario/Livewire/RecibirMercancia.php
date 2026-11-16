<?php

namespace App\Modules\Inventario\Livewire;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Inventario\Actions\RegistrarRecepcion;
use App\Modules\Inventario\Consultas\ActasDeRecepcion;
use App\Modules\Inventario\Consultas\ProveedoresDelPanel;
use App\Modules\Inventario\Data\LineaRecibida;
use App\Modules\Inventario\Data\RecepcionDeMercancia;
use App\Modules\Inventario\Exceptions\RecepcionRechazada;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * La recepción técnica en pantalla (HU-04.3): proveedor autorizado, factura y
 * un renglón por lote. Lo que se ve aquí (si pide temperatura, el nombre del
 * producto) es ayuda para quien recibe; lo que decide es la acción. Lo que
 * llega del navegador se convierte a texto o número antes de usarlo: un dato
 * manipulado da un error del formulario, no un error del servidor.
 */
final class RecibirMercancia extends Component
{
    public ?string $proveedorId = null;

    public string $numeroFactura = '';

    public string $observaciones = '';

    public bool $esOtraEntregaDeLaFactura = false;

    /** @var list<array<string, mixed>> */
    public array $lineas = [];

    /** Una por formulario: si el envío se repite (una respuesta perdida), no duplica. */
    #[Locked]
    public string $clave = '';

    #[Locked]
    public ?int $actaId = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('inventario.registrar_entrada'), 403);
    }

    public function mount(): void
    {
        $this->nuevoFormulario();
    }

    public function agregarLinea(): void
    {
        $this->lineas[] = ['buscar' => '', 'productoId' => null, 'nombre' => '', 'frio' => false, 'numeroLote' => '', 'vencimiento' => '', 'cantidad' => '', 'costoUnitario' => '', 'empaque' => '', 'temperatura' => ''];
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

    public function elegirProducto(int $i, int $productoId, ConsultaCatalogo $catalogo): void
    {
        $producto = $catalogo->producto($productoId);
        if ($producto === null || ! isset($this->lineas[$i])) {
            return;
        }

        // Otro producto: la temperatura anotada era del anterior.
        $this->lineas[$i] = [...$this->lineas[$i], 'productoId' => $producto->id, 'nombre' => $producto->nombre, 'frio' => $producto->requiereCadenaFrio, 'buscar' => '', 'temperatura' => ''];
    }

    public function cambiarProducto(int $i): void
    {
        if (isset($this->lineas[$i])) {
            $this->lineas[$i] = [...$this->lineas[$i], 'productoId' => null, 'nombre' => '', 'frio' => false, 'temperatura' => ''];
        }
    }

    public function registrar(RegistrarRecepcion $registrar): void
    {
        $this->resetErrorBag();

        $lineas = array_map(fn ($l): LineaRecibida => new LineaRecibida(
            self::entero(self::campo($l, 'productoId')),
            self::texto(self::campo($l, 'numeroLote')),
            self::texto(self::campo($l, 'vencimiento')),
            self::texto(self::campo($l, 'cantidad')),
            self::texto(self::campo($l, 'costoUnitario')),
            match (self::texto(self::campo($l, 'empaque'))) {
                'bueno' => true, 'averiado' => false, default => null
            },
            self::texto(self::campo($l, 'temperatura')),
        ), array_values($this->lineas));

        try {
            $acta = $registrar->handle(new RecepcionDeMercancia(
                self::entero($this->proveedorId), $this->numeroFactura, $lineas, (int) auth()->id(), now()->toImmutable(),
                $this->observaciones, $this->clave, $this->esOtraEntregaDeLaFactura,
            ));
        } catch (RecepcionRechazada $rechazo) {
            $this->addError($rechazo->linea === null ? $rechazo->campo : "lineas.{$rechazo->linea}.{$rechazo->campo}", $rechazo->getMessage());

            return;
        }

        $this->actaId = $acta->id;
        $this->nuevoFormulario();
    }

    public function nuevaRecepcion(): void
    {
        $this->actaId = null;
    }

    public function render(ProveedoresDelPanel $proveedores, ConsultaCatalogo $catalogo, ActasDeRecepcion $actas): View
    {
        return view('inventario::livewire.recibir-mercancia', [
            'proveedores' => $proveedores->autorizados(now()->toImmutable()),
            'resultados' => array_map(
                fn ($l): array => self::entero(self::campo($l, 'productoId')) === null ? $catalogo->buscar(self::texto(self::campo($l, 'buscar')), 8) : [],
                array_values($this->lineas),
            ),
            'acta' => $this->actaId === null ? null : $actas->una($this->actaId),
        ])->layout('components.layouts.panel', ['titulo' => 'Recibir mercancía']);
    }

    private function nuevoFormulario(): void
    {
        $this->reset('proveedorId', 'numeroFactura', 'observaciones', 'esOtraEntregaDeLaFactura', 'lineas');
        $this->clave = (string) Str::uuid();
        $this->agregarLinea();
    }

    private static function campo(mixed $linea, string $clave): mixed
    {
        return is_array($linea) ? ($linea[$clave] ?? null) : null;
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
