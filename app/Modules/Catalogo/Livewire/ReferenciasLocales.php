<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Actions\DescartarFusion;
use App\Modules\Catalogo\Actions\EditarReferenciaLocal;
use App\Modules\Catalogo\Actions\FusionarReferenciaLocal;
use App\Modules\Catalogo\Consultas\ProductosSobrePrecioMaximo;
use App\Modules\Catalogo\Consultas\ReferenciasLocales as Consulta;
use App\Modules\Catalogo\Data\ResultadoFusion;
use App\Modules\Catalogo\Exceptions\ReferenciaLocalRechazada;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Las referencias locales del maestro de la droguería (HU-03.6): las que el
 * regente creó para medicamentos que todavía no están en el INVIMA, las que el
 * INVIMA ya trae (para fusionarlas o descartar la propuesta, viendo las dos
 * lado a lado) y la corrección de su registro, su vencimiento y su CUM.
 */
final class ReferenciasLocales extends Component
{
    #[Locked]
    public ?string $aviso = null;

    /** La que se está corrigiendo y la versión que se vio. */
    #[Locked]
    public ?int $editando = null;

    #[Locked]
    public int $versionEditando = 0;

    public string $registro = '';

    public string $vence = '';

    public string $cum = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('maestro.clasificar'), 403);
    }

    public function mount(): void
    {
        $this->aviso = session('aviso');
    }

    public function fusionar(int $localId, FusionarReferenciaLocal $fusionar, ProductosSobrePrecioMaximo $sobreElMaximo): void
    {
        $this->aviso = null;
        try {
            $resultado = $fusionar->handle($localId, (int) auth()->id());
        } catch (ReferenciaLocalRechazada|AuthorizationException $rechazo) {
            $this->addError('fusion', $rechazo->getMessage());

            return;
        }

        $invima = $resultado->invima;
        $partes = ["Fusionada con «{$invima->nombre_comercial}» del INVIMA."];
        $partes[] = $resultado->productoMovido !== null ? 'Su producto ahora usa esa referencia.' : 'No se movió ningún producto.';
        $partes[] = match ($resultado->clasificacion) {
            ResultadoFusion::CLASIFICACION_TOMADA => 'La del INVIMA tomó la clasificación de la local.',
            ResultadoFusion::CLASIFICACION_RESPETADA => "La del INVIMA ya estaba clasificada ({$invima->condicion_venta->etiqueta()}) y se respetó.",
            default => 'La del INVIMA contiene un principio de control especial: quedó por clasificar; clasifíquela en su ficha antes de vender.',
        };
        $sobre = $sobreElMaximo->contar($invima->id, $invima->precio_maximo_regulado);
        if ($sobre > 0) {
            $partes[] = 'El precio del producto supera el máximo regulado de la del INVIMA: no se venderá hasta bajarlo.';
        }
        $this->aviso = implode(' ', $partes);
    }

    public function descartar(int $localId, DescartarFusion $descartar): void
    {
        $this->aviso = null;
        try {
            $descartar->handle($localId, (int) auth()->id());
        } catch (ReferenciaLocalRechazada|AuthorizationException $rechazo) {
            $this->addError('fusion', $rechazo->getMessage());

            return;
        }
        $this->aviso = 'Propuesta descartada: la referencia local sigue como estaba, sin CUM. Si conoce el CUM correcto, corríjala.';
    }

    public function editar(int $localId, Consulta $locales): void
    {
        $local = $locales->deLaDrogueria()->first(fn ($l) => $l->id === $localId && $l->fusionada_con === null);
        if ($local === null) {
            return;
        }
        $this->resetErrorBag();
        $this->aviso = null;
        $this->editando = $local->id;
        $this->versionEditando = $local->version;
        $this->registro = $local->registro_sanitario;
        $this->vence = $local->vence_registro?->format('Y-m-d') ?? '';
        $this->cum = (string) $local->cum_invima;
    }

    public function cancelarEdicion(): void
    {
        $this->reset('editando', 'registro', 'vence', 'cum');
        $this->resetErrorBag();
    }

    public function guardarEdicion(EditarReferenciaLocal $editar): void
    {
        if ($this->editando === null) {
            return;
        }
        $this->resetErrorBag();
        try {
            $editar->handle($this->editando, $this->versionEditando, $this->registro, $this->vence, $this->cum, (int) auth()->id(), now()->toDateTimeImmutable());
        } catch (ReferenciaLocalRechazada $rechazo) {
            $this->addError(['registro_sanitario' => 'registro', 'vence_registro' => 'vence', 'cum_invima' => 'cum'][$rechazo->campo] ?? 'registro', $rechazo->getMessage());

            return;
        } catch (AuthorizationException $negado) {
            $this->addError('registro', $negado->getMessage());

            return;
        }

        $this->aviso = 'Referencia corregida.';
        $this->cancelarEdicion();
    }

    public function render(Consulta $locales): View
    {
        return view('catalogo::livewire.referencias-locales', ['locales' => $locales->deLaDrogueria()])
            ->layout('components.layouts.panel', ['titulo' => 'Referencias locales del maestro']);
    }
}
