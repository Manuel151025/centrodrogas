<?php

namespace App\Support\Seguridad;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las cabeceras de seguridad de toda respuesta (skill de seguridad, §6).
 *
 * - Nadie puede mostrar el sitio dentro de un marco (clickjacking), ni el
 *   navegador adivinar tipos de archivo, ni un formulario mandar datos a otro
 *   sitio.
 * - El micrófono queda permitido para el propio sitio: el asistente de voz de
 *   la tienda lo usará (ADR-14). Cámara y ubicación, no.
 * - HSTS solo si la petición llegó por HTTPS (detrás de Traefik, con los
 *   proxies de confianza): en local, sin HTTPS, no se envía.
 * - Mientras la tienda no abra al público (sprint 4), nada se indexa en los
 *   buscadores: `X-Robots-Tag` hasta que `SITIO_INDEXABLE` sea verdadero.
 *
 * Sin una CSP de scripts por ahora: Livewire y Alpine usan scripts en línea;
 * una CSP con nonce va con la tienda (pendiente en doc 03).
 */
final class CabecerasDeSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);
        $cabeceras = $respuesta->headers;

        $cabeceras->set('X-Content-Type-Options', 'nosniff');
        $cabeceras->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $cabeceras->set('X-Frame-Options', 'DENY');
        $cabeceras->set('Content-Security-Policy', "frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
        $cabeceras->set('Permissions-Policy', 'camera=(), geolocation=(), microphone=(self)');

        if ($request->isSecure()) {
            $cabeceras->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (! config('app.indexable')) {
            $cabeceras->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $respuesta;
    }
}
