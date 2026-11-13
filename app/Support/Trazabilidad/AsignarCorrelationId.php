<?php

namespace App\Support\Trazabilidad;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware global, el primero de la pila: abre cada petición con un
 * `correlation_id` nuevo y lo devuelve en la cabecera `X-Correlation-Id`,
 * para que soporte pueda pedirle a quien vio un error el número que lleva a
 * sus logs. Va primero para que todo lo que pase después, incluso un error
 * de otro middleware, ya lo lleve.
 *
 * La IP y el navegador no se toman aquí: a esta altura `TrustProxies` todavía
 * no ha corrido y la IP sería la del proxy. Eso lo hace
 * RegistrarOrigenDeLaPeticion, al final de la pila global.
 */
final class AsignarCorrelationId
{
    public const CABECERA = 'X-Correlation-Id';

    public function handle(Request $request, Closure $next): Response
    {
        $id = CorrelationId::iniciar();

        $respuesta = $next($request);
        $respuesta->headers->set(self::CABECERA, $id);

        return $respuesta;
    }
}
