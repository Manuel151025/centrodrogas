<?php

namespace App\Modules\Identidad\Models;

use App\Support\Tenancy\AmbitoDrogueria;
use Spatie\Permission\Models\Permission;

/**
 * Permiso de spatie/permission con la guarda de RF02-04 por el camino
 * inverso: un permiso exclusivo (`formulas.validar`, `maestro.clasificar`)
 * asignado a un rol llega a todos sus miembros.
 */
class Permiso extends Permission
{
    public function assignRole(...$roles)
    {
        $this->exigirRegistroALosMiembrosDe($roles);

        return parent::assignRole(...$roles);
    }

    /** spatie quita los roles actuales antes de asignar: se verifica antes. */
    public function syncRoles(...$roles)
    {
        $this->exigirRegistroALosMiembrosDe($roles);

        return parent::syncRoles(...$roles);
    }

    /** @param  array<int, mixed>  $roles */
    private function exigirRegistroALosMiembrosDe(array $roles): void
    {
        if (! PersonalSanitario::esExclusivo($this->name)) {
            return;
        }

        foreach (collect($roles)->flatten()->filter() as $rol) {
            PersonalSanitario::exigirVigenteA(
                $this->getStoredRole($rol)->users()->withoutGlobalScope(AmbitoDrogueria::class)->get(),
            );
        }
    }
}
