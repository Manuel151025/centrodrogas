<?php

namespace App\Modules\Identidad\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Inicio del panel y la pantalla de seguridad de la cuenta. Solo arma lo que
 * la vista muestra: los cambios los hacen las rutas de Fortify.
 */
final class PanelController
{
    public function inicio(Request $request): View
    {
        return view('identidad::panel.inicio', ['usuario' => $request->user()]);
    }

    public function seguridad(Request $request): View
    {
        $usuario = $request->user();
        $porConfirmar = $usuario->two_factor_secret !== null && $usuario->two_factor_confirmed_at === null;

        return view('identidad::panel.seguridad', [
            'usuario' => $usuario,
            'activa' => $usuario->hasEnabledTwoFactorAuthentication(),
            'porConfirmar' => $porConfirmar,
            'qr' => $porConfirmar ? $usuario->twoFactorQrCodeSvg() : null,
            'clave' => $porConfirmar ? decrypt($usuario->two_factor_secret) : null,
            // Los códigos se muestran una sola vez: justo después de confirmar o de regenerarlos.
            'codigos' => in_array(session('status'), ['two-factor-authentication-confirmed', 'recovery-codes-generated'], true)
                ? $usuario->recoveryCodes()
                : [],
        ]);
    }
}
