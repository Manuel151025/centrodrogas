<?php

namespace App\Support\Autorizacion;

use Illuminate\Auth\Access\AuthorizationException;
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
    /** @throws AuthorizationException */
    public function exigir(int $userId, string $mensaje, string ...$permisos): void
    {
        $usuario = Auth::guard('web')->getProvider()->retrieveById($userId);

        // Una cuenta desactivada no firma, tampoco desde la consola o un job.
        if ($usuario === null || $usuario->getAttribute('activo') === false) {
            throw new AuthorizationException($mensaje);
        }

        foreach ($permisos as $permiso) {
            if ($usuario === null || ! Gate::forUser($usuario)->allows($permiso)) {
                throw new AuthorizationException($mensaje);
            }
        }
    }
}
