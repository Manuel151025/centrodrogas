<?php

use App\Modules\Catalogo\Livewire\ClasificarMedicamento;
use App\Modules\Catalogo\Livewire\ColaPorClasificar;
use App\Modules\Catalogo\Livewire\ListaControlEspecial;
use Illuminate\Support\Facades\Route;

/*
 * El maestro en el panel (HU-03.2). Solo el regente con registro vigente:
 * `permiso:maestro.clasificar` deja el intento en la bitácora si no lo es.
 */

Route::middleware(['panel', 'permiso:maestro.clasificar'])->prefix('panel/maestro')->name('panel.maestro.')->group(function () {
    Route::get('/', ColaPorClasificar::class)->name('cola');
    Route::get('/control-especial', ListaControlEspecial::class)->name('control-especial');
    Route::get('/{maestro}', ClasificarMedicamento::class)->whereNumber('maestro')->name('clasificar');
});
