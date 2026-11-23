<?php

namespace App\Modules\Identidad\Database\Seeders;

use App\Modules\Identidad\Enums\PermisoBase;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\Permiso;
use App\Modules\Identidad\Models\Rol;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles base (RF02-01) y sus permisos (RF02-02), con mínimo privilegio.
 *
 * Los roles base los manda el código, no el panel (doc 03 §6.3): el seeder
 * corre en cada despliegue, crea lo que falta y deja cada rol exactamente con
 * su lista, agregando lo que le falta y quitando lo que le sobra. Lo hace por
 * diferencia y no con `syncPermissions`, que volvería a entregar
 * formulas.validar al director técnico y la guarda de RF02-04 haría fallar el
 * despliegue si a un regente se le venció el registro.
 *
 * Cada rol es una lista blanca, también el administrador: un permiso nuevo no
 * le llega a nadie hasta que alguien lo agregue aquí. El administrador no
 * lleva formulas.validar, porque entonces no se le podría asignar a nadie sin
 * registro sanitario. El propietario, que es regente, necesita además el rol
 * director_tecnico, que se le asigna a mano después de registrar su registro
 * sanitario (todavía no hay pantalla para eso).
 */
final class RolesYPermisosSeeder extends Seeder
{
    /** @return array<string, list<PermisoBase>> */
    public static function permisosPorRol(): array
    {
        return [
            RolBase::Cliente->value => [],
            RolBase::Vendedor->value => [
                PermisoBase::ProductosVer, PermisoBase::InventarioVer, PermisoBase::InventarioRegistrarEntrada,
                PermisoBase::PedidosVer, PermisoBase::PedidosGestionar, PermisoBase::MostradorVender,
            ],
            RolBase::DirectorTecnico->value => [
                PermisoBase::ProductosVer, PermisoBase::InventarioVer, PermisoBase::InventarioAjustar,
                PermisoBase::InventarioBloquearLote, PermisoBase::PedidosVer, PermisoBase::FormulasVer,
                PermisoBase::FormulasValidar, PermisoBase::MaestroClasificar,
                // Recibe mercancía y verifica a los proveedores (HU-04.3a y HU-04.3, decisión del propietario).
                PermisoBase::InventarioRegistrarEntrada, PermisoBase::ProveedoresAutorizar,
                // Solo el regente ajusta lo de control especial (HU-04.6, Res. 1478 de 2006).
                PermisoBase::InventarioAjustarControlEspecial,
                // Solo el regente da de baja los vencidos y firma el acta (HU-04.7, decisión del regente).
                PermisoBase::InventarioDarDeBaja,
                // Solo el regente registra y firma el inventario inicial (HU-05.7).
                PermisoBase::InventarioInicial,
            ],
            RolBase::Domiciliario->value => [PermisoBase::EntregasPropias],
            RolBase::Administrador->value => [
                PermisoBase::ProductosVer, PermisoBase::ProductosCrear, PermisoBase::ProductosEditar,
                PermisoBase::PreciosEditar, PermisoBase::InventarioVer, PermisoBase::InventarioRegistrarEntrada,
                PermisoBase::InventarioAjustar, PermisoBase::InventarioBloquearLote, PermisoBase::ProveedoresGestionar,
                PermisoBase::PedidosVer,
                PermisoBase::PedidosGestionar, PermisoBase::MostradorVender, PermisoBase::FormulasVer,
                PermisoBase::EntregasGestionar, PermisoBase::ReportesVer, PermisoBase::UsuariosGestionar,
                PermisoBase::ConfiguracionEditar,
            ],
        ];
    }

    public function run(): void
    {
        // Antes y después: con la caché vieja (un respaldo restaurado, Redis
        // sin vaciar) findOrCreate "encontraría" permisos que ya no existen.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function (): void {
            foreach (PermisoBase::cases() as $permiso) {
                Permiso::findOrCreate($permiso->value, 'web');
            }

            foreach (self::permisosPorRol() as $nombre => $permisos) {
                $this->ajustar(Rol::findOrCreate($nombre, 'web'), array_map(fn (PermisoBase $p): string => $p->value, $permisos));
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @param  list<string>  $deseados */
    private function ajustar(Rol $rol, array $deseados): void
    {
        $actuales = $rol->permissions()->pluck('name')->all();

        $faltan = array_values(array_diff($deseados, $actuales));
        $sobran = array_values(array_diff($actuales, $deseados));

        if ($faltan !== []) {
            $rol->givePermissionTo($faltan);
        }

        foreach ($sobran as $permiso) {
            $rol->revokePermissionTo($permiso);
        }
    }
}
