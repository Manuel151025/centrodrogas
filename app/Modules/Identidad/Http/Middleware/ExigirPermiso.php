<?php

namespace App\Modules\Identidad\Http\Middleware;

use App\Support\Auditoria\Bitacora;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `permiso:maestro.clasificar` en una ruta: sin el permiso, 403, y el intento
 * queda en la bitácora (criterio de M02: «un vendedor que intente acceder por
 * URL directa… recibe 403 y queda registrado el intento»).
 *
 * El permiso se pregunta con can(), así que pasa por User::hasPermissionTo:
 * un permiso exclusivo sin registro sanitario vigente cuenta como no tenerlo.
 *
 * `permiso:a,b` deja pasar a quien tenga CUALQUIERA de los dos (la lista de
 * proveedores la ven quien los gestiona y quien los autoriza, HU-04.3a). Para
 * exigir los dos, dos middlewares: `permiso:a`, `permiso:b`.
 */
final class ExigirPermiso
{
    public function __construct(private readonly Bitacora $bitacora) {}

    public function handle(Request $request, Closure $next, string ...$permisos): Response
    {
        $usuario = $request->user();

        if ($usuario === null || ! collect($permisos)->contains(fn (string $permiso): bool => $usuario->can($permiso))) {
            if ($usuario !== null) {
                $this->bitacora->registrar('usuario.acceso_denegado', $usuario->getAuthIdentifier(), 'usuario', $usuario->getAuthIdentifier(), despues: [
                    'permiso' => implode('|', $permisos),
                    'ruta' => $request->route()?->getName() ?? $request->path(),
                ]);
            }

            abort(403);
        }

        return $next($request);
    }
}
