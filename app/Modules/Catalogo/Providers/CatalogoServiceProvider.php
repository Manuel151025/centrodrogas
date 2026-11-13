<?php

namespace App\Modules\Catalogo\Providers;

use App\Modules\Catalogo\Console\ComandoImportarMaestro;
use App\Modules\Catalogo\Consultas\ConsultaCatalogoEloquent;
use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Support\ModuleServiceProvider;

/**
 * Maestro INVIMA, productos, categorías y códigos de barras.
 */
class CatalogoServiceProvider extends ModuleServiceProvider
{
    protected function registrarBindings(): void
    {
        $this->app->bind(ConsultaCatalogo::class, ConsultaCatalogoEloquent::class);
    }

    protected function arrancar(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ComandoImportarMaestro::class]);
        }
    }
}
