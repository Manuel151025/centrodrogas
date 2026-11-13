<?php

namespace App\Modules\Identidad\Seguridad;

use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;

/**
 * Cuando el cambio de contraseña falla (enlace vencido, inventado o de otro
 * correo), Fortify dice por qué. «Ese correo no existe» frente a «el enlace no
 * sirve» revelaría qué correos tienen cuenta: la respuesta es una sola.
 */
final class RespuestaUniformeDeRestablecimiento implements FailedPasswordResetResponse
{
    public function __construct(protected string $status) {}

    public function toResponse($request): RedirectResponse
    {
        return back()->withInput($request->only('email'))->withErrors(['email' => trans('passwords.token')]);
    }
}
