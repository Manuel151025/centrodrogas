<?php

namespace App\Modules\Identidad\Actions;

use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Exceptions\AdministradorRechazado;
use App\Modules\Identidad\Models\Rol;
use App\Modules\Identidad\Models\User;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Crea una cuenta de administrador de una droguería: personal (RF01-08) con
 * los roles administrador y vendedor, porque el propietario también vende.
 *
 * No le da director_tecnico: ese rol lleva formulas.validar y exige registro
 * sanitario vigente (RF02-04). Se asigna a mano después de registrar el
 * registro sanitario; todavía no hay pantalla para eso.
 *
 * La contraseña llega en claro solo hasta aquí, se guarda como hash y está
 * marcada como sensible: si algo falla, la traza de la excepción no la lleva
 * a los logs. Los datos se validan antes de tocar la base, para que un error
 * de longitud no termine en una excepción de SQL con el hash adentro.
 */
final class CrearAdministrador
{
    private const LARGO_NOMBRE = 100;

    public function handle(
        int $drogueriaId,
        string $nombre,
        string $apellidos,
        string $email,
        #[SensitiveParameter] string $contrasena,
        bool $adicional = false,
    ): User {
        [$nombre, $apellidos, $email] = [trim($nombre), trim($apellidos), mb_strtolower(trim($email))];
        $this->verificar($nombre, $apellidos, $email, $contrasena);

        if (! $adicional && $this->hayAdministradorEn($drogueriaId)) {
            throw AdministradorRechazado::yaHayAdministrador();
        }

        return DB::transaction(function () use ($drogueriaId, $nombre, $apellidos, $email, $contrasena): User {
            $administrador = (new User)->forceFill([
                'drogueria_id' => $drogueriaId,
                'nombre' => $nombre,
                'apellidos' => $apellidos,
                'email' => $email,
                'password' => $contrasena,
                'activo' => true,
            ]);
            $administrador->save();

            $administrador->assignRole(RolBase::Administrador, RolBase::Vendedor);

            return $administrador;
        });
    }

    private function verificar(string $nombre, string $apellidos, string $email, #[SensitiveParameter] string $contrasena): void
    {
        foreach (['nombre' => $nombre, 'apellidos' => $apellidos] as $campo => $valor) {
            if ($valor === '' || mb_strlen($valor) > self::LARGO_NOMBRE) {
                throw AdministradorRechazado::datoInvalido($campo);
            }
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 255) {
            throw AdministradorRechazado::datoInvalido('correo');
        }

        if (mb_strlen($contrasena) < AdministradorRechazado::LONGITUD_MINIMA) {
            throw AdministradorRechazado::contrasenaCorta();
        }

        // Sin ámbito: el correo es único entre clientes, personal de cualquier
        // droguería y cuentas borradas. Una cuenta existente nunca se toca.
        if (User::withoutGlobalScopes()->where('email', $email)->exists()) {
            throw AdministradorRechazado::correoExistente($email);
        }

        if (Rol::query()->whereIn('name', [RolBase::Administrador->value, RolBase::Vendedor->value])->count() !== 2) {
            throw AdministradorRechazado::sinRoles();
        }
    }

    private function hayAdministradorEn(int $drogueriaId): bool
    {
        return User::withoutGlobalScopes()
            ->where('drogueria_id', $drogueriaId)
            ->whereHas('roles', fn ($rol) => $rol->where('name', RolBase::Administrador->value))
            ->exists();
    }
}
