<?php

namespace App\Modules\Catalogo\Providers;

use App\Modules\Catalogo\Console\ComandoImportarMaestro;
use App\Modules\Catalogo\Console\ComandoLimpiarImportaciones;
use App\Modules\Catalogo\Console\ComandoReindexarMaestro;
use App\Modules\Catalogo\Consultas\CodigosDeBarrasEloquent;
use App\Modules\Catalogo\Consultas\ConsultaCatalogoEloquent;
use App\Modules\Catalogo\Contracts\CodigosDeBarras;
use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Livewire\ActivarMedicamento;
use App\Modules\Catalogo\Livewire\AlertaAvisosInvima;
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
use App\Support\ModuleServiceProvider;
use Livewire\Livewire;

/**
 * Maestro INVIMA, productos, categorías y códigos de barras.
 */
class CatalogoServiceProvider extends ModuleServiceProvider
{
    protected function registrarBindings(): void
    {
        $this->app->bind(ConsultaCatalogo::class, ConsultaCatalogoEloquent::class);
        $this->app->bind(CodigosDeBarras::class, CodigosDeBarrasEloquent::class);
    }

    protected function arrancar(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ComandoImportarMaestro::class, ComandoReindexarMaestro::class, ComandoLimpiarImportaciones::class]);
        }

        // Fuera de App\Livewire, Livewire necesita saber cómo se llaman.
        Livewire::component('catalogo.cola-por-clasificar', ColaPorClasificar::class);
        Livewire::component('catalogo.clasificar-medicamento', ClasificarMedicamento::class);
        Livewire::component('catalogo.lista-control-especial', ListaControlEspecial::class);
        Livewire::component('catalogo.avisos-invima', AvisosInvima::class);
        Livewire::component('catalogo.alerta-avisos-invima', AlertaAvisosInvima::class);
        Livewire::component('catalogo.referencias-locales', ReferenciasLocales::class);
        Livewire::component('catalogo.crear-referencia-local', CrearReferenciaLocal::class);
        Livewire::component('catalogo.activar-medicamento', ActivarMedicamento::class);
        Livewire::component('catalogo.crear-producto', CrearProducto::class);
        Livewire::component('catalogo.lista-codigos-de-barras', ListaCodigosDeBarras::class);
        Livewire::component('catalogo.lista-productos', ListaProductos::class);
        Livewire::component('catalogo.ficha-producto', FichaProducto::class);
        Livewire::component('catalogo.importar-lista', ImportarLista::class);
    }
}
