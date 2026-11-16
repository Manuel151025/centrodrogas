<?php

namespace App\Modules\Inventario\Providers;

use App\Modules\Inventario\Consultas\ConsultaInventarioEloquent;
use App\Modules\Inventario\Contracts\ConsultaInventario;
use App\Modules\Inventario\Livewire\FichaProveedor;
use App\Modules\Inventario\Livewire\ListaProveedores;
use App\Support\ModuleServiceProvider;
use Livewire\Livewire;

/**
 * Proveedores, lotes, movimientos inmutables y descuento FEFO.
 */
class InventarioServiceProvider extends ModuleServiceProvider
{
    protected function registrarBindings(): void
    {
        $this->app->bind(ConsultaInventario::class, ConsultaInventarioEloquent::class);
    }

    protected function arrancar(): void
    {
        // Fuera de App\Livewire, Livewire necesita saber cómo se llaman.
        Livewire::component('inventario.lista-proveedores', ListaProveedores::class);
        Livewire::component('inventario.ficha-proveedor', FichaProveedor::class);
    }
}
