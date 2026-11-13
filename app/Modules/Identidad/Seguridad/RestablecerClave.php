<?php

namespace App\Modules\Identidad\Seguridad;

use App\Modules\Identidad\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/**
 * Guarda la contraseña nueva cuando alguien la restablece con el enlace del
 * correo (RF01-04, ADR-13). La política es una sola, Password::defaults(),
 * definida en IdentidadServiceProvider (doc 07 #9).
 */
final class RestablecerClave implements ResetsUserPasswords
{
    /** @param  array<string, string>  $input */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ])->validate();

        $user->forceFill(['password' => $input['password']])->save();
    }
}
