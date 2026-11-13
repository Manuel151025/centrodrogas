<?php

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware del grupo `web`: en cada petición deja establecida la droguería
 * del sitio, antes de que nadie consulte nada (ADR-04, ADR-13). El proveedor
 * de usuarios ya la necesita para buscar a quien inicia sesión.
 *
 * Hoy el sitio es de una sola droguería: la única activa. Falla cerrado si no
 * hay ninguna o si hay más de una; con la segunda droguería, la de cada
 * petición saldrá del dominio (doc 03, ADR-04).
 */
final class EstablecerDrogueriaDelSitio
{
    public function __construct(private readonly DrogueriaActual $drogueria) {}

    public function handle(Request $request, Closure $next): Response
    {
        $activas = Drogueria::query()->where('activa', true)->limit(2)->pluck('id');

        if ($activas->count() !== 1) {
            throw SinDrogueriaActual::delSitio($activas->count());
        }

        $this->drogueria->establecer((int) $activas->first());

        return $next($request);
    }
}
