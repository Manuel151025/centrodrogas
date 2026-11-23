<?php

namespace App\Modules\Inventario\Providers;

use App\Modules\Inventario\Consultas\ConsultaInventarioEloquent;
use App\Modules\Inventario\Consultas\ConsultaProveedoresEloquent;
use App\Modules\Inventario\Contracts\ConsultaInventario;
use App\Modules\Inventario\Contracts\ConsultaProveedores;
use App\Modules\Inventario\Livewire\ActaDeBaja;
use App\Modules\Inventario\Livewire\ActasDeRecepcion;
use App\Modules\Inventario\Livewire\AlertaVencimientos;
use App\Modules\Inventario\Livewire\BajoMinimo;
use App\Modules\Inventario\Livewire\CargarInventarioInicial;
use App\Modules\Inventario\Livewire\FichaProveedor;
use App\Modules\Inventario\Livewire\ListaProveedores;
use App\Modules\Inventario\Livewire\LotesDelProducto;
use App\Modules\Inventario\Livewire\RecibirMercancia;
use App\Modules\Inventario\Livewire\Vencimientos;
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
        $this->app->bind(ConsultaProveedores::class, ConsultaProveedoresEloquent::class);
    }

    protected function arrancar(): void
    {
        // Fuera de App\Livewire, Livewire necesita saber cómo se llaman.
        Livewire::component('inventario.lista-proveedores', ListaProveedores::class);
        Livewire::component('inventario.ficha-proveedor', FichaProveedor::class);
        Livewire::component('inventario.recibir-mercancia', RecibirMercancia::class);
        Livewire::component('inventario.actas-de-recepcion', ActasDeRecepcion::class);
        Livewire::component('inventario.lotes-del-producto', LotesDelProducto::class);
        Livewire::component('inventario.vencimientos', Vencimientos::class);
        Livewire::component('inventario.acta-de-baja', ActaDeBaja::class);
        Livewire::component('inventario.alerta-vencimientos', AlertaVencimientos::class);
        Livewire::component('inventario.bajo-minimo', BajoMinimo::class);
        Livewire::component('inventario.cargar-inventario-inicial', CargarInventarioInicial::class);
    }
}
