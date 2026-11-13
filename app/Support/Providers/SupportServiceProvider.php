<?php

namespace App\Support\Providers;

use App\Support\ModuleServiceProvider;
use App\Support\Tenancy\DrogueriaActual;
use App\Support\Trazabilidad\RegistrarOrigenDeLaPeticion;
use Illuminate\Log\Context\Repository;
use Illuminate\Support\Facades\Context;

/**
 * Infraestructura transversal: tenancy y trazabilidad. No es un módulo de
 * negocio, pero usa la misma convención para cargar sus migraciones desde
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

    protected function arrancar(): void
    {
        // El correlation_id viaja a los jobs; la IP y el navegador de quien
        // hizo la petición, no: son datos personales (Ley 1581 de 2012) que
        // quedarían copiados en `jobs`, `failed_jobs` y Redis. Lo que un job
        // audite lo hace el sistema, sin IP.
        Context::dehydrating(function (Repository $contexto): void {
            $contexto->forgetHidden([RegistrarOrigenDeLaPeticion::IP, RegistrarOrigenDeLaPeticion::NAVEGADOR]);
        });
    }
}
