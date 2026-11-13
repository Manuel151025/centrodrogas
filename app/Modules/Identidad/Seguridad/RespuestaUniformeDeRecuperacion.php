<?php

namespace App\Modules\Identidad\Seguridad;

use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;

/**
 * Cuando se pide el enlace para cambiar la contraseña con un correo que no
 * existe (o demasiado seguido), Fortify responde con un error. Responder
 * distinto que cuando sí existe le diría a cualquiera qué correos tienen
 * cuenta en el panel. Esta respuesta es idéntica a la de éxito.
 */
final class RespuestaUniformeDeRecuperacion implements FailedPasswordResetLinkRequestResponse
{
    public function __construct(protected string $status) {}

    public function toResponse($request): RedirectResponse
    {
        return back()->with('status', trans('passwords.sent'));
    }
}
