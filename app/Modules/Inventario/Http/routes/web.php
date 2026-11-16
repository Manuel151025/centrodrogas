<?php

use App\Modules\Inventario\Livewire\ActasDeRecepcion;
use App\Modules\Inventario\Livewire\FichaProveedor;
use App\Modules\Inventario\Livewire\ListaProveedores;
use App\Modules\Inventario\Livewire\RecibirMercancia;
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
});
