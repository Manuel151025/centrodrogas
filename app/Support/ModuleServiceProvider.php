<?php

namespace App\Support;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use ReflectionClass;

/**
 * Base de los providers de módulo (doc 03 §3.3).
 *
 * Cada módulo de app/Modules/ registra lo suyo — migraciones, vistas, rutas,
 * bindings y listeners — extendiendo esta clase. Todo se descubre por
 * convención a partir de la ubicación del provider, de modo que agregar un
 * módulo es crear una carpeta y registrar un provider.
 *
 * Convenciones (todas opcionales: si la carpeta no existe, no pasa nada):
 *
 *   Modules/<Modulo>/Database/migrations/   → migraciones
 *   Modules/<Modulo>/Resources/views/       → vistas, con el namespace del módulo
 *   Modules/<Modulo>/Http/routes/web.php    → rutas con middleware `web`
 *   Modules/<Modulo>/Http/routes/api.php    → rutas con middleware `api`, prefijo /api
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->registrarBindings();
    }

    public function boot(): void
    {
        $this->cargarMigraciones();
        $this->cargarVistas();
        $this->cargarRutas();
        $this->registrarEventos();
        $this->arrancar();
    }

    /**
     * Bindings del contenedor: contrato → implementación (ADR-06).
     * Es lo único que el módulo le ofrece al resto del sistema por inyección.
     */
    protected function registrarBindings(): void
    {
        //
    }

    /**
     * Eventos de dominio a los que este módulo reacciona (doc 03 §4).
     * Siempre eventos de OTROS módulos: nadie llama a nadie, se escucha.
     *
     * @return array<class-string, array<int, class-string>>
     */
    protected function eventos(): array
    {
        return [];
    }

    /**
     * Gancho para lo que no cubre la convención: políticas, componentes
     * Livewire, comandos, tareas programadas.
     */
    protected function arrancar(): void
    {
        //
    }

    /**
     * Nombre del módulo en snake_case. Se usa como namespace de vistas
     * y como prefijo de rutas nombradas.
     */
    protected function modulo(): string
    {
        return Str::snake(Str::replaceLast('ServiceProvider', '', class_basename($this)));
    }

    /** Raíz del módulo en disco, deducida de dónde vive el provider. */
    protected function rutaDelModulo(string $subcarpeta = ''): string
    {
        $raiz = dirname((new ReflectionClass($this))->getFileName(), 2);

        return $subcarpeta === '' ? $raiz : $raiz.'/'.$subcarpeta;
    }

    private function cargarMigraciones(): void
    {
        $ruta = $this->rutaDelModulo('Database/migrations');

        if (is_dir($ruta)) {
            $this->loadMigrationsFrom($ruta);
        }
    }

    private function cargarVistas(): void
    {
        $ruta = $this->rutaDelModulo('Resources/views');

        if (is_dir($ruta)) {
            $this->loadViewsFrom($ruta, $this->modulo());
        }
    }

    private function cargarRutas(): void
    {
        $web = $this->rutaDelModulo('Http/routes/web.php');

        if (is_file($web)) {
            Route::middleware('web')->group($web);
        }

        $api = $this->rutaDelModulo('Http/routes/api.php');

        if (is_file($api)) {
            Route::middleware('api')->prefix('api')->group($api);
        }
    }

    private function registrarEventos(): void
    {
        foreach ($this->eventos() as $evento => $listeners) {
            foreach ($listeners as $listener) {
                Event::listen($evento, $listener);
            }
        }
    }
}
