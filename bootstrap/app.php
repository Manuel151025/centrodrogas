<?php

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
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
