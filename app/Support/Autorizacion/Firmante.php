<?php

namespace App\Support\Autorizacion;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Quien firma una acción tiene que tener los permisos, también si
 * la acción se llama desde otro lado que no sea la pantalla (consola, otro
 * módulo, una prueba). El usuario se busca por el proveedor de autenticación:
 * ningún módulo conoce el modelo de Identidad. Lo usan Catalogo e Inventario.
 */
final class Firmante
{
    /**
     * Todos los permisos dados.
     *
     * @throws AuthorizationException
     */
    public function exigir(int $userId, string $mensaje, string ...$permisos): void
    {
        $usuario = $this->usuarioActivo($userId, $mensaje);

        foreach ($permisos as $permiso) {
            if (! Gate::forUser($usuario)->allows($permiso)) {
                throw new AuthorizationException($mensaje);
            }
        }
    }

    /**
     * Al menos uno de los permisos dados (por ejemplo, el regente o el
     * administrador quitan un código de barras mal asociado).
     *
     * @throws AuthorizationException
     */
    public function exigirAlguno(int $userId, string $mensaje, string ...$permisos): void
    {
        $usuario = $this->usuarioActivo($userId, $mensaje);

        foreach ($permisos as $permiso) {
            if (Gate::forUser($usuario)->allows($permiso)) {
                return;
            }
        }

        throw new AuthorizationException($mensaje);
    }

    /** Una cuenta desactivada no firma, tampoco desde la consola o un job. */
    private function usuarioActivo(int $userId, string $mensaje): Authenticatable
    {
        $usuario = Auth::guard('web')->getProvider()->retrieveById($userId);

        if ($usuario === null || $usuario->getAttribute('activo') === false) {
            throw new AuthorizationException($mensaje);
        }

        return $usuario;
    }
}
