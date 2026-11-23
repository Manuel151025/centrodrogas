<?php

use App\Modules\Catalogo\Livewire\ActivarMedicamento;
use App\Modules\Catalogo\Livewire\AvisosInvima;
use App\Modules\Catalogo\Livewire\ClasificarMedicamento;
use App\Modules\Catalogo\Livewire\ColaPorClasificar;
use App\Modules\Catalogo\Livewire\CrearProducto;
use App\Modules\Catalogo\Livewire\CrearReferenciaLocal;
use App\Modules\Catalogo\Livewire\FichaProducto;
use App\Modules\Catalogo\Livewire\ImportarLista;
use App\Modules\Catalogo\Livewire\ListaCodigosDeBarras;
use App\Modules\Catalogo\Livewire\ListaControlEspecial;
use App\Modules\Catalogo\Livewire\ListaProductos;
use App\Modules\Catalogo\Livewire\ReferenciasLocales;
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
    // Importar una lista en Excel o CSV (M05, HU-05.1).
    Route::get('/importar', ImportarLista::class)->name('importar');
});

// La lista y la ficha de productos (HU-04.4): las ve quien ve productos; el
// precio lo cambia el administrador, y eso lo exige la acción.
Route::middleware(['panel', 'permiso:productos.ver'])->prefix('panel/productos')->name('panel.productos.')->group(function () {
    Route::get('/', ListaProductos::class)->name('lista');
    Route::get('/{producto}', FichaProducto::class)->where('producto', '[0-9]{1,10}')->name('ficha');
});

// Códigos de barras mal asociados (HU-03.4): los quitan el regente o el administrador.
Route::middleware(['panel', 'permiso:maestro.clasificar,productos.editar'])->get('/panel/productos/codigos', ListaCodigosDeBarras::class)->name('panel.productos.codigos');

Route::middleware(['panel', 'permiso:maestro.clasificar'])->prefix('panel/maestro')->name('panel.maestro.')->group(function () {
    Route::get('/', ColaPorClasificar::class)->name('cola');
    Route::get('/control-especial', ListaControlEspecial::class)->name('control-especial');
    // Lo que cambió en el INVIMA sobre productos de la droguería (HU-03.5).
    Route::get('/avisos', AvisosInvima::class)->name('avisos');
    // Medicamentos que todavía no están en el INVIMA, de esta droguería (HU-03.6).
    Route::get('/locales', ReferenciasLocales::class)->name('locales');
    Route::get('/locales/nueva', CrearReferenciaLocal::class)->name('locales.nueva');
    Route::get('/{maestro}', ClasificarMedicamento::class)->whereNumber('maestro')->name('clasificar');
});
