<?php

namespace App\Modules\Identidad\Models\Concerns;

use App\Modules\Identidad\Models\PersonalSanitario;

/**
 * RF02-04: reconoce si una asignación de spatie/permission involucra un
 * permiso que exige registro sanitario, resolviendo nombres, ids, enums y
 * modelos exactamente como los resuelve spatie.
 */
trait ExigeRegistroSanitario
{
    /** @param  array<int, mixed>  $permisos */
    protected function incluyePermisoExclusivo(array $permisos): bool
    {
        return collect($permisos)->flatten()->filter()->contains(
            fn ($permiso): bool => PersonalSanitario::esExclusivo($this->getStoredPermission($permiso)->name),
        );
    }

    /** @param  array<int, mixed>  $roles */
    protected function incluyeRolConPermisoExclusivo(array $roles): bool
    {
        return collect($roles)->flatten()->filter()->contains(
            fn ($rol): bool => $this->getStoredRole($rol)->permissions->contains(
                fn ($permiso): bool => PersonalSanitario::esExclusivo($permiso->name),
            ),
        );
    }
}
