<?php

namespace App\Modules\Identidad\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * El panel no ofrece «recordarme», pero Fortify lo acepta si llega en la
 * petición: la cookie duraría 400 días y volvería a entrar sin contraseña y
 * sin el código de dos pasos, en un computador que comparten tres cajas.
 * Aquí se quita antes de que Fortify lo vea.
 */
final class SinRecordarme
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->request->remove('remember');
        $request->query->remove('remember');

        return $next($request);
    }
}
