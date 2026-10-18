<?php

namespace App\Support\Providers;

use App\Support\ModuleServiceProvider;
use App\Support\Tenancy\DrogueriaActual;

/**
 * Infraestructura transversal: tenancy por ahora. No es un módulo de negocio,
 * pero usa la misma convención para cargar sus migraciones desde
 * app/Support/Database/migrations.
 */
class SupportServiceProvider extends ModuleServiceProvider
{
    protected function registrarBindings(): void
    {
        // Una instancia por petición o por job: la droguería de una petición
        // nunca se arrastra a la siguiente.
        $this->app->scoped(DrogueriaActual::class);
    }
}
