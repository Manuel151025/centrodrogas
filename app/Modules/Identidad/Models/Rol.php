<?php

namespace App\Modules\Identidad\Models;

use App\Modules\Identidad\Models\Concerns\ExigeRegistroSanitario;
use App\Support\Tenancy\AmbitoDrogueria;
use Spatie\Permission\Models\Role;

/**
 * Rol de spatie/permission con la guarda de RF02-04: si un rol recibe
 * formulas.validar, todos sus miembros pasan a tenerlo, así que todos
 * —de cualquier droguería— tienen que tener registro sanitario vigente.
 */
class Rol extends Role
{
    use ExigeRegistroSanitario;

    public function givePermissionTo(...$permissions)
    {
        $this->exigirRegistroASusMiembrosSiRecibe($permissions);

        return parent::givePermissionTo(...$permissions);
    }

    /** spatie quita los permisos actuales antes de asignar: se verifica antes. */
    public function syncPermissions(...$permissions)
    {
        $this->exigirRegistroASusMiembrosSiRecibe($permissions);

        return parent::syncPermissions(...$permissions);
    }

    /** @param  array<int, mixed>  $permisos */
    private function exigirRegistroASusMiembrosSiRecibe(array $permisos): void
    {
        if ($this->exists && $this->incluyePermisoExclusivo($permisos)) {
            PersonalSanitario::exigirVigenteA($this->users()->withoutGlobalScope(AmbitoDrogueria::class)->get());
        }
    }
}
