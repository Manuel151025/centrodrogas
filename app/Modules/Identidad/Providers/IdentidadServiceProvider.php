<?php

namespace App\Modules\Identidad\Providers;

use App\Modules\Identidad\Console\ComandoCrearAdministrador;
use App\Modules\Identidad\Consultas\ConsultaPersonalSanitarioEloquent;
use App\Modules\Identidad\Consultas\DocumentosLegales;
use App\Modules\Identidad\Contracts\ConsultaPersonalSanitario;
use App\Modules\Identidad\Seguridad\HuellaDocumento;
use App\Support\ModuleServiceProvider;

/**
 * Usuarios, roles y permisos, personal sanitario, direcciones y consentimientos.
 */
class IdentidadServiceProvider extends ModuleServiceProvider
{
    protected function registrarBindings(): void
    {
        $this->app->bind(ConsultaPersonalSanitario::class, ConsultaPersonalSanitarioEloquent::class);

        $this->app->singleton(HuellaDocumento::class, fn () => new HuellaDocumento(config('identidad.clave_huella_documento')));

        $this->app->singleton(DocumentosLegales::class, fn () => new DocumentosLegales($this->rutaDelModulo('Resources/legal')));
    }

    protected function arrancar(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ComandoCrearAdministrador::class]);
        }
    }
}
