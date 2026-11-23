<?php

use App\Modules\Inventario\Livewire\ActaDeBaja;
use App\Modules\Inventario\Livewire\ActasDeRecepcion;
use App\Modules\Inventario\Livewire\BajoMinimo;
use App\Modules\Inventario\Livewire\CargarInventarioInicial;
use App\Modules\Inventario\Livewire\FichaProveedor;
use App\Modules\Inventario\Livewire\ListaProveedores;
use App\Modules\Inventario\Livewire\LotesDelProducto;
use App\Modules\Inventario\Livewire\RecibirMercancia;
use App\Modules\Inventario\Livewire\Vencimientos;
use Illuminate\Support\Facades\Route;

/*
 * Proveedores (HU-04.3a). Los ven quien los gestiona (administrador) y quien
 * los autoriza (regente): `permiso:a,b` deja pasar con cualquiera de los dos.
 * Qué puede hacer cada uno lo deciden la ficha y, sobre todo, las acciones.
 */
Route::middleware(['panel', 'permiso:proveedores.gestionar,proveedores.autorizar'])->prefix('panel/proveedores')->name('panel.proveedores.')->group(function () {
    Route::get('/', ListaProveedores::class)->name('lista');
    Route::get('/nuevo', FichaProveedor::class)->middleware('permiso:proveedores.gestionar')->name('nuevo');
    Route::get('/{proveedor}', FichaProveedor::class)->whereNumber('proveedor')->name('ficha');
});

// Recepción técnica (HU-04.3): vendedor, regente y administrador.
Route::middleware(['panel', 'permiso:inventario.registrar_entrada'])->prefix('panel/inventario')->name('panel.inventario.')->group(function () {
    Route::get('/recibir', RecibirMercancia::class)->name('recibir');
});

// Las actas de recepción, para consultarlas: quien ve el inventario.
Route::middleware(['panel', 'permiso:inventario.ver'])->prefix('panel/inventario')->name('panel.inventario.')->group(function () {
    Route::get('/actas', ActasDeRecepcion::class)->name('actas');
    // Los lotes de un producto y su ajuste por conteo (HU-04.6): ajustar lo exige la acción.
    Route::get('/productos/{producto}', LotesDelProducto::class)->where('producto', '[0-9]{1,10}')->name('lotes');
    // Lo que sale de la venta y lo que ya salió, con su baja (HU-04.7): dar de baja lo exige la acción.
    Route::get('/vencimientos', Vencimientos::class)->name('vencimientos');
    Route::get('/bajas/{acta}', ActaDeBaja::class)->where('acta', '[0-9]{1,10}')->name('baja');
    // Los productos en su mínimo o por debajo (HU-04.8).
    Route::get('/bajo-minimo', BajoMinimo::class)->name('bajo-minimo');
    // El inventario inicial (HU-05.7): lo registra y firma el regente (lo exige la acción); las actas, quien ve el inventario.
    Route::get('/inicial', CargarInventarioInicial::class)->name('inicial');
});
