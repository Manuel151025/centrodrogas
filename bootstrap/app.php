<?php

use App\Support\Tenancy\EstablecerDrogueriaDelSitio;
use App\Support\Trazabilidad\AsignarCorrelationId;
use App\Support\Trazabilidad\RegistrarOrigenDeLaPeticion;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Primero que todo: lo que pase después, incluso un error, ya lleva su correlation_id.
        $middleware->prepend(AsignarCorrelationId::class);
        // Al final: la IP se lee después de TrustProxies, o sería la de Traefik.
        $middleware->append(RegistrarOrigenDeLaPeticion::class);
        // Antes de la sesión: al reanudarla, el proveedor de usuarios ya busca con la droguería puesta.
        $middleware->prependToGroup('web', EstablecerDrogueriaDelSitio::class);

        // Detrás de Traefik, la IP del cliente solo existe si se confía en el
        // proxy: sin esto, la bitácora guarda la de Traefik y el límite de
        // intentos por IP se vuelve uno solo para todo el mundo. Solo la red de
        // Traefik, nunca '*' (cualquiera podría inventar su X-Forwarded-For).
        $proxies = array_values(array_filter(array_map('trim', explode(',', (string) env('PROXIES_DE_CONFIANZA', '')))));
        if ($proxies !== []) {
            $middleware->trustProxies(at: $proxies);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
