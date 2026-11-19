<?php

namespace App\Modules\Catalogo\Livewire;

use App\Modules\Catalogo\Consultas\AvisosDelPanel;
use App\Modules\Catalogo\Consultas\ReferenciasLocales;
use Illuminate\View\View;
use Livewire\Component;

/** La tarjeta del tablero del regente: cuántos avisos del INVIMA tiene sin ver (HU-03.5). */
final class AlertaAvisosInvima extends Component
{
    public function boot(): void
    {
        abort_unless(auth()->user()?->can('maestro.clasificar'), 403);
    }

    public function render(AvisosDelPanel $avisos, ReferenciasLocales $locales): View
    {
        return view('catalogo::livewire.alerta-avisos-invima', [
            'pendientes' => $avisos->cuantosPendientes(),
            'importacion' => $avisos->ultimaImportacion(),
            'porFusionar' => $locales->cuantasPorFusionar(),
        ]);
    }
}
