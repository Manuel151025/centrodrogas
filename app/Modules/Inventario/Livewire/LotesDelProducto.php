<?php

namespace App\Modules\Inventario\Livewire;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Contracts\ProductoCatalogo;
use App\Modules\Inventario\Actions\AjustarLote;
use App\Modules\Inventario\Consultas\LotesDelPanel;
use App\Modules\Inventario\Exceptions\AjusteRechazado;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Los lotes de un producto y su ajuste por conteo físico (HU-04.6). Quien
 * ajusta abre el ajuste, cuenta y escribe lo que contó; la pantalla manda la
 * diferencia contra lo que mostraba al abrir, y la acción la aplica sobre el
 * lote bloqueado: si se vendió algo mientras tanto, no se pierde. Si otra
 * persona ajustó el mismo lote mientras tanto, se rechaza
 * (`ultimoAjusteVisto`).
 */
final class LotesDelProducto extends Component
{
    #[Locked]
    public int $productoId;

    /** El lote que se está ajustando, lo que mostraba al abrir el ajuste y el último ajuste que tenía. */
    #[Locked]
    public ?int $ajustando = null;

    #[Locked]
    public int $cantidadMostrada = 0;

    #[Locked]
    public int $ultimoAjusteVisto = 0;

    #[Locked]
    public string $clave = '';

    public string $contado = '';

    public string $motivo = '';

    #[Locked]
    public ?string $aviso = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('inventario.ver'), 403);
    }

    public function mount(ConsultaCatalogo $catalogo, int $producto): void
    {
        abort_if($catalogo->producto($producto) === null, 404);
        $this->productoId = $producto;
    }

    public function abrirAjuste(int $loteId, LotesDelPanel $lotes): void
    {
        $lote = $lotes->deProducto($this->productoId)->firstWhere('id', $loteId);
        if ($lote === null) {
            return;
        }

        $this->resetErrorBag();
        $this->aviso = null;
        $this->ajustando = $lote->id;
        $this->cantidadMostrada = $lote->cantidad_actual;
        $this->ultimoAjusteVisto = $lotes->ultimoAjuste($lote->id);
        $this->clave = (string) Str::uuid();
        $this->reset('contado', 'motivo');
    }

    public function cancelar(): void
    {
        $this->reset('ajustando', 'contado', 'motivo');
        $this->resetErrorBag();
    }

    public function ajustar(AjustarLote $ajustar): void
    {
        if ($this->ajustando === null) {
            return;
        }
        $this->resetErrorBag();

        // «1.200» o «1 200» son mil doscientas.
        $contado = str_replace(['.', ' '], '', trim($this->contado));
        if (! ctype_digit($contado) || strlen($contado) > 7) {
            $this->addError('contado', 'Escriba cuántas unidades contó, en número entero.');

            return;
        }

        try {
            $movimiento = $ajustar->handle($this->ajustando, (int) $contado - $this->cantidadMostrada, $this->motivo, $this->clave, (int) auth()->id(), $this->ultimoAjusteVisto);
        } catch (AjusteRechazado $rechazo) {
            $this->addError($rechazo->campo === 'cantidad' ? 'contado' : $rechazo->campo, $rechazo->getMessage());

            return;
        } catch (AuthorizationException $negado) {
            $this->addError('contado', $negado->getMessage());

            return;
        }

        $this->aviso = "Lote ajustado: de {$movimiento->saldo_anterior} a {$movimiento->saldo_nuevo} unidades.";
        if ($movimiento->saldo_anterior !== $this->cantidadMostrada) {
            // Lo que cambió entre que se abrió el ajuste y se guardó (ventas): ya está descontado.
            $this->aviso .= " Mientras contaba, el lote pasó de {$this->cantidadMostrada} a {$movimiento->saldo_anterior} unidades por ventas u otros movimientos; eso ya está tenido en cuenta.";
        }
        $this->reset('ajustando', 'contado', 'motivo');
    }

    public function render(LotesDelPanel $lotes, ConsultaCatalogo $catalogo): View
    {
        $producto = $catalogo->producto($this->productoId) ?? abort(404);

        return view('inventario::livewire.lotes-del-producto', [
            'producto' => $producto,
            'lotes' => $lotes->deProducto($this->productoId),
            'movimientos' => $lotes->movimientos($this->productoId),
            'puedeAjustar' => $this->puedeAjustar($producto),
        ])->layout('components.layouts.panel', ['titulo' => 'Lotes de '.$producto->nombre]);
    }

    /** La misma regla que `AjustarLote`: control especial o por clasificar, solo el regente. */
    private function puedeAjustar(ProductoCatalogo $producto): bool
    {
        $usuario = auth()->user();
        $estricto = $producto->condicionVenta->esControlEspecial() || ($producto->esMedicamento && ! $producto->clasificado);

        return $usuario->can('inventario.ajustar') && (! $estricto || $usuario->can('inventario.ajustar_control_especial'));
    }
}
