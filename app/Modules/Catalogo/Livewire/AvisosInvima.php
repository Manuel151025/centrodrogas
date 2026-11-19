<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Actions\MarcarAvisoVisto;
use App\Modules\Catalogo\Actions\MarcarTodosLosAvisosVistos;
use App\Modules\Catalogo\Consultas\AvisosDelPanel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Los avisos del INVIMA para el regente (HU-03.5): qué productos suyos
 * cambiaron de estado de registro o dejaron de figurar en el listado de
 * vigentes. Los marca como vistos uno a uno, o todos los que tiene en
 * pantalla. También le dice si la última importación salió mal o si el
 * maestro lleva mucho sin actualizarse.
 */
final class AvisosInvima extends Component
{
    public const MOSTRAR = 200;

    #[Locked]
    public ?string $aviso = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('maestro.clasificar'), 403);
    }

    public function enterado(int $avisoId, MarcarAvisoVisto $marcar): void
    {
        $this->aviso = null;
        try {
            $marcar->handle($avisoId, (int) auth()->id());
        } catch (AuthorizationException $negado) {
            $this->addError('avisos', $negado->getMessage());
        }
    }

    /** Todos los pendientes hasta el más reciente que se ve en pantalla. */
    public function enteradoDeTodos(MarcarTodosLosAvisosVistos $marcar, AvisosDelPanel $avisos): void
    {
        $this->aviso = null;
        $ultimo = $avisos->pendientes(1)->first();
        if ($ultimo === null) {
            return;
        }

        try {
            $marcados = $marcar->handle($ultimo->id, (int) auth()->id());
        } catch (AuthorizationException $negado) {
            $this->addError('avisos', $negado->getMessage());

            return;
        }
        $this->aviso = $marcados === 1 ? 'Se marcó 1 aviso como visto.' : "Se marcaron {$marcados} avisos como vistos.";
    }

    public function render(AvisosDelPanel $avisos): View
    {
        return view('catalogo::livewire.avisos-invima', [
            'avisos' => $avisos->pendientes(self::MOSTRAR),
            'total' => $avisos->cuantosPendientes(),
            'importacion' => $avisos->ultimaImportacion(),
        ])->layout('components.layouts.panel', ['titulo' => 'Avisos del INVIMA']);
    }
}
