<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Actions\ClasificarMedicamento as Clasificar;
use App\Modules\Catalogo\Consultas\AdvertenciaControlEspecial;
use App\Modules\Catalogo\Consultas\ProductosSobrePrecioMaximo;
use App\Modules\Catalogo\Exceptions\ClasificacionRechazada;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Shared\Enums\CondicionVenta;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * La ficha del regente para clasificar un medicamento (HU-03.2): los datos del
 * INVIMA a la vista y el formulario. La decisión la guarda la acción, con la
 * `version` que el regente vio: si los datos cambiaron mientras tanto, no se
 * guarda y la ficha se recarga.
 */
final class ClasificarMedicamento extends Component
{
    public CatalogoMaestro $maestro;

    #[Locked]
    public int $version = 0;

    public string $condicion = '';

    public string $cadenaFrio = '';

    public string $precioMaximo = '';

    public string $motivo = '';

    /**
     * En cada petición, también en cada acción de Livewire (otra petición, que
     * no pasa por la ruta): no se confía solo en los middlewares persistentes.
     */
    public function boot(): void
    {
        abort_unless(auth()->user()?->can('maestro.clasificar'), 403);
    }

    public function mount(CatalogoMaestro $maestro): void
    {
        $this->cargar($maestro);
    }

    public function guardar(Clasificar $clasificar, ProductosSobrePrecioMaximo $sobreElMaximo): mixed
    {
        $this->validate([
            'condicion' => ['required', Rule::enum(CondicionVenta::class)],
            'cadenaFrio' => ['required', Rule::in(['si', 'no'])],
            'precioMaximo' => ['nullable', 'string', 'max:20'],
            'motivo' => ['nullable', 'string', 'max:500'],
        ], attributes: [
            'condicion' => 'la condición de venta',
            'cadenaFrio' => 'si necesita cadena de frío',
            'precioMaximo' => 'el precio máximo regulado',
            'motivo' => 'el motivo',
        ]);

        try {
            $maestro = $clasificar->handle(
                $this->maestro->id,
                $this->version,
                CondicionVenta::from($this->condicion),
                $this->cadenaFrio === 'si',
                $this->precioMaximo,
                (int) auth()->id(),
                $this->motivo,
            );
        } catch (ClasificacionRechazada $rechazo) {
            if ($rechazo->campo === 'version') {
                $this->cargar($this->maestro->fresh());
            }
            $this->addError($rechazo->campo, $rechazo->getMessage());

            return null;
        }

        $aviso = "Clasificado: {$maestro->nombre_comercial}.";
        $porEncima = $sobreElMaximo->contar($maestro->id, $maestro->precio_maximo_regulado);
        if ($porEncima > 0) {
            $aviso .= $porEncima === 1
                ? ' Ojo: un producto activo tiene el precio por encima del máximo y no se podrá vender hasta bajarlo.'
                : " Ojo: {$porEncima} productos activos tienen el precio por encima del máximo y no se podrán vender hasta bajarlo.";
        }
        session()->flash('aviso', $aviso);

        return $this->redirectRoute('panel.maestro.cola');
    }

    public function render(AdvertenciaControlEspecial $advertencia): View
    {
        return view('catalogo::livewire.clasificar-medicamento', [
            'enLaLista' => $advertencia->para($this->maestro->principio_activo),
            'eraControlEspecial' => $this->maestro->porClasificar() && $this->maestro->condicion_venta === CondicionVenta::ControlEspecial,
            'condiciones' => CondicionVenta::cases(),
        ])->layout('components.layouts.panel', ['titulo' => 'Clasificar un medicamento']);
    }

    private function cargar(CatalogoMaestro $maestro): void
    {
        $this->maestro = $maestro;
        $this->version = $maestro->version;

        // Lo que está por clasificar llega con valores de relleno (bajo
        // fórmula, con frío): el regente elige, no confirma lo que vino.
        [$this->condicion, $this->cadenaFrio, $this->precioMaximo] = $maestro->porClasificar()
            ? ['', '', '']
            : [$maestro->condicion_venta->value, $maestro->requiere_cadena_frio ? 'si' : 'no', (string) $maestro->precio_maximo_regulado];
    }
}
