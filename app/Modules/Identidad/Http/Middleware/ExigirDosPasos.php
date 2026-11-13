<?php

namespace App\Modules\Identidad\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Quien decide (administrador, regente: User::PERMISOS_QUE_EXIGEN_DOS_PASOS)
 * no usa el panel sin la verificación en dos pasos confirmada: hasta
 * configurarla, solo llega a la pantalla donde se configura (ADR-13).
 */
final class ExigirDosPasos
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario !== null && $usuario->debeUsarDosPasos() && ! $usuario->hasEnabledTwoFactorAuthentication()) {
            return redirect()->route('panel.seguridad')
                ->with('aviso', 'Para entrar al panel, configura primero la verificación en dos pasos.');
        }

        return $next($request);
    }
}
