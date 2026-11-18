<?php

namespace App\Modules\Inventario\Livewire;

use App\Modules\Inventario\Actions\DarDeBajaPorVencimiento;
use App\Modules\Inventario\Consultas\Vencimientos as ConsultaVencimientos;
use App\Modules\Inventario\Data\LoteEnRiesgo;
use App\Modules\Inventario\Exceptions\BajaRechazada;
use App\Modules\Shared\Valores\Pesos;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Lo que sale de la venta por vida útil en los próximos 90 días, por tramos
 * de 30, y lo que ya salió, con su baja (HU-04.7). Las alertas se cuentan
 * desde el último día de venta, no desde el vencimiento.
 */
final class Vencimientos extends Component
{
    /**
     * Los lotes marcados para la baja, como «id:version» del lote que se vio:
     * si el lote cambia antes de firmar, la acción lo rechaza. La acción
     * vuelve a revisar todo.
     *
     * @var list<string>
     */
    public array $seleccion = [];

    public string $gestor = '';

    public string $certificado = '';

    public string $entregadoEl = '';

    #[Locked]
    public string $clave = '';

    #[Locked]
    public ?int $actaRegistrada = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('inventario.ver'), 403);
    }

    public function mount(): void
    {
        $this->clave = (string) Str::uuid();
        $this->entregadoEl = now()->format('Y-m-d');
    }

    public function darDeBaja(DarDeBajaPorVencimiento $baja): void
    {
        $this->resetErrorBag();
        $this->actaRegistrada = null;

        try {
            $acta = $baja->handle(
                $this->vistos(),
                $this->gestor, $this->certificado, $this->entregadoEl, $this->clave,
                (int) auth()->id(), now()->toDateTimeImmutable(),
            );
        } catch (BajaRechazada $rechazo) {
            $this->addError($rechazo->campo, $rechazo->getMessage());

            return;
        } catch (AuthorizationException $negado) {
            $this->addError('lotes', $negado->getMessage());

            return;
        }

        $this->actaRegistrada = $acta->id;
        $this->reset('seleccion', 'gestor', 'certificado');
        $this->clave = (string) Str::uuid();
    }

    /** @return array<int, int> [lote_id => version que se vio] */
    private function vistos(): array
    {
        $vistos = [];
        foreach ($this->seleccion as $valor) {
            if (preg_match('/^(\d{1,10}):(\d{1,10})$/', (string) $valor, $partes) === 1) {
                $vistos[(int) $partes[1]] = (int) $partes[2];
            }
        }

        return $vistos;
    }

    public function render(ConsultaVencimientos $vencimientos): View
    {
        ['porSalir' => $porSalir, 'fuera' => $fuera] = $vencimientos->resumen(now()->toDateTimeImmutable());

        // Lo marcado que ya no está en la lista (o cambió) se desmarca: si no, cada intento fallaría igual.
        $marcables = array_map(fn (LoteEnRiesgo $l): string => "{$l->lote->id}:{$l->lote->version}", array_filter($fuera, fn (LoteEnRiesgo $l): bool => ! $l->esControlEspecial));
        $this->seleccion = array_values(array_intersect(array_map('strval', $this->seleccion), $marcables));

        $tramos = [];
        foreach ([30, 60, 90] as $tramo) {
            $tramos[$tramo] = array_values(array_filter($porSalir, fn (LoteEnRiesgo $l): bool => $l->tramo() === $tramo));
        }

        return view('inventario::livewire.vencimientos', [
            'tramos' => $tramos,
            'fuera' => $fuera,
            'suma' => fn (array $lotes): string => Pesos::deCentavos(array_sum(array_map(fn (LoteEnRiesgo $l): int => $l->valor->centavos, $lotes)))->paraLeer(),
            'puedeDarDeBaja' => auth()->user()->can('inventario.dar_de_baja'),
        ])->layout('components.layouts.panel', ['titulo' => 'Vencimientos']);
    }
}
