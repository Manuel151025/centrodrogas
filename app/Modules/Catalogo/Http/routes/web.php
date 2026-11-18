<?php

use App\Modules\Catalogo\Livewire\ActivarMedicamento;
use App\Modules\Catalogo\Livewire\ClasificarMedicamento;
use App\Modules\Catalogo\Livewire\ColaPorClasificar;
use App\Modules\Catalogo\Livewire\CrearProducto;
use App\Modules\Catalogo\Livewire\ListaCodigosDeBarras;
use App\Modules\Catalogo\Livewire\ListaControlEspecial;
use Illuminate\Support\Facades\Route;

/*
 * El maestro en el panel (HU-03.2). Solo el regente con registro vigente:
 * `permiso:maestro.clasificar` deja el intento en la bitácora si no lo es.
 */

// Activar medicamentos del maestro (HU-04.1) y crear productos no
// farmacéuticos (HU-04.2), con su precio: solo el administrador.
Route::middleware(['panel', 'permiso:productos.crear', 'permiso:precios.editar'])->prefix('panel/productos')->name('panel.productos.')->group(function () {
    Route::get('/activar', ActivarMedicamento::class)->name('activar');
    Route::get('/nuevo', CrearProducto::class)->name('nuevo');
});

// Códigos de barras mal asociados (HU-03.4): los quitan el regente o el administrador.
Route::middleware(['panel', 'permiso:maestro.clasificar,productos.editar'])->get('/panel/productos/codigos', ListaCodigosDeBarras::class)->name('panel.productos.codigos');

Route::middleware(['panel', 'permiso:maestro.clasificar'])->prefix('panel/maestro')->name('panel.maestro.')->group(function () {
    Route::get('/', ColaPorClasificar::class)->name('cola');
    Route::get('/control-especial', ListaControlEspecial::class)->name('control-especial');
    Route::get('/{maestro}', ClasificarMedicamento::class)->whereNumber('maestro')->name('clasificar');
});
