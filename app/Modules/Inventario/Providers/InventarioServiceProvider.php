<?php

namespace App\Modules\Inventario\Providers;

use App\Modules\Inventario\Consultas\ConsultaInventarioEloquent;
use App\Modules\Inventario\Contracts\ConsultaInventario;
use App\Support\ModuleServiceProvider;

/**
 * Proveedores, lotes, movimientos inmutables y descuento FEFO.
 */
class InventarioServiceProvider extends ModuleServiceProvider
{
    protected function registrarBindings(): void
    {
        $this->app->bind(ConsultaInventario::class, ConsultaInventarioEloquent::class);
    }
}
