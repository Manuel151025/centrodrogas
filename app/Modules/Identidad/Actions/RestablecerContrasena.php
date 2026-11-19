<?php

namespace App\Modules\Identidad\Actions;

use App\Modules\Identidad\Exceptions\AdministradorRechazado;
use App\Modules\Identidad\Exceptions\RestablecimientoRechazado;
use App\Modules\Identidad\Models\User;
use App\Support\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Le pone una contraseña nueva a una cuenta del personal desde la terminal
 * (doc 11): mientras no haya correo, la recuperación por enlace está apagada
 * y esta es la manera de volver a entrar.
 *
 * - La contraseña se pide sin eco en la terminal, llega en claro solo hasta
 *   aquí, se guarda como hash y está marcada como sensible.
 * - Las sesiones abiertas de esa cuenta se cierran (skill de seguridad, §1):
 *   si alguien conocía la contraseña vieja, deja de estar adentro.
 * - La verificación en dos pasos no se toca: sigue pidiéndose.
 * - Queda en la bitácora, sin la contraseña. Lo hace alguien con acceso al
 *   servidor, no un usuario del panel: `user_id` nulo.
 */
final class RestablecerContrasena
{
    public function __construct(private readonly Bitacora $bitacora) {}

    public function handle(int $drogueriaId, string $email, #[SensitiveParameter] string $contrasena): User
    {
        if (mb_strlen($contrasena) < AdministradorRechazado::LONGITUD_MINIMA) {
            throw RestablecimientoRechazado::contrasenaCorta();
        }

        return DB::transaction(function () use ($drogueriaId, $email, $contrasena): User {
            $usuario = User::query()
                ->withoutGlobalScopes()
                ->where('drogueria_id', $drogueriaId)
                ->where('email', mb_strtolower(trim($email)))
                ->lockForUpdate()
                ->first()
                ?? throw RestablecimientoRechazado::sinCuenta();

            $usuario->forceFill(['password' => $contrasena, 'remember_token' => null])->save();
            DB::table('sessions')->where('user_id', $usuario->id)->delete();

            $this->bitacora->registrar('usuario.contrasena_restablecida', null, 'user', $usuario->id, [], ['por' => 'terminal'], $drogueriaId);

            return $usuario;
        });
    }
}
