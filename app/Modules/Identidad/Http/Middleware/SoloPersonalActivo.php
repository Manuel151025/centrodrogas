<?php

namespace App\Modules\Identidad\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * En cada petición del panel, no solo al ingresar: quien está adentro tiene
 * que seguir pudiendo entrar (User::puedeEntrarAlPanel). Una cuenta que se
 * desactiva con la sesión abierta sale en la petición siguiente, y una sesión
 * de cliente, el día que los clientes tengan ingreso (M01), no sirve aquí.
 */
final class SoloPersonalActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario !== null && ! $usuario->puedeEntrarAlPanel()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => trans('auth.failed')]);
        }

        return $next($request);
    }
}
