<?php

namespace App\Support\Trazabilidad;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware global, al final de la pila: deja la IP y el navegador de la
 * petición como contexto oculto, para la bitácora `auditoria`.
 *
 * - Va después de `TrustProxies`: detrás de Traefik, la IP del cliente solo
 *   existe una vez que el proxy se reconoce como de confianza.
 * - Oculto, porque el contexto oculto no se escribe en los logs. Tampoco viaja
 *   a los jobs: SupportServiceProvider lo quita al serializar el contexto, para
 *   que la IP no quede en `jobs`, `failed_jobs` ni Redis.
 * - El navegador lo manda el cliente y puede traer bytes que no son UTF-8: se
 *   limpian, porque MySQL rechazaría la fila y, con ella, la acción auditada.
 */
final class RegistrarOrigenDeLaPeticion
{
    public const IP = 'ip';

    public const NAVEGADOR = 'user_agent';

    public function handle(Request $request, Closure $next): Response
    {
        Context::addHidden(self::IP, $request->ip());
        Context::addHidden(self::NAVEGADOR, mb_substr(mb_scrub((string) $request->userAgent(), 'UTF-8'), 0, 255));

        return $next($request);
    }
}
