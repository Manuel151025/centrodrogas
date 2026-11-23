<?php

use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\PermisoBase;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Exceptions\RegistroSanitarioRequerido;
use App\Modules\Identidad\Models\Permiso;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\Rol;
use App\Modules\Identidad\Models\User;
use Illuminate\Support\Facades\DB;

/*
 * Roles base (RF02-01) y permisos (RF02-02) con mínimo privilegio. El seeder
 * corre en cada despliegue: idempotente, por lista blanca, y sin caerse
 * porque a un regente se le venció el registro.
 *
 * Los conjuntos van escritos aquí y no se leen del seeder: si alguien le
 * agrega un permiso a un rol, esta prueba tiene que fallar.
 */

function sembrarRolesYPermisos(): void
{
    (new RolesYPermisosSeeder)->run();
}

/** @return list<string> */
function permisosDelRol(RolBase $rol): array
{
    return Rol::findByName($rol->value)->permissions()->pluck('name')->sort()->values()->all();
}

it('crea los cinco roles base y todo el catálogo de permisos', function () {
    sembrarRolesYPermisos();

    expect(Rol::pluck('name')->sort()->values()->all())->toBe(['administrador', 'cliente', 'director_tecnico', 'domiciliario', 'vendedor'])
        ->and(Permiso::count())->toBe(count(PermisoBase::cases()));
});

it('cada rol tiene exactamente sus permisos', function (RolBase $rol, array $permisos) {
    sembrarRolesYPermisos();

    expect(permisosDelRol($rol))->toBe(collect($permisos)->sort()->values()->all());
})->with([
    'cliente' => [RolBase::Cliente, []],
    'domiciliario' => [RolBase::Domiciliario, ['entregas.propias']],
    'vendedor' => [RolBase::Vendedor, [
        'productos.ver', 'inventario.ver', 'inventario.registrar_entrada', 'pedidos.ver', 'pedidos.gestionar', 'mostrador.vender',
    ]],
    'director técnico' => [RolBase::DirectorTecnico, [
        'productos.ver', 'inventario.ver', 'inventario.ajustar', 'inventario.bloquear_lote', 'pedidos.ver', 'formulas.ver', 'formulas.validar',
        'maestro.clasificar', 'inventario.registrar_entrada', 'proveedores.autorizar', 'inventario.ajustar_control_especial',
        'inventario.dar_de_baja', 'inventario.inventario_inicial',
    ]],
    'administrador' => [RolBase::Administrador, [
        'productos.ver', 'productos.crear', 'productos.editar', 'precios.editar', 'inventario.ver', 'inventario.registrar_entrada',
        'inventario.ajustar', 'inventario.bloquear_lote', 'proveedores.gestionar', 'pedidos.ver', 'pedidos.gestionar', 'mostrador.vender', 'formulas.ver',
        'entregas.gestionar', 'reportes.ver', 'usuarios.gestionar', 'configuracion.editar',
    ]],
]);

it('solo el director técnico tiene :dataset, y la guarda de RF02-04 vigila ese mismo permiso', function (string $permiso) {
    sembrarRolesYPermisos();

    $conElPermiso = collect(RolBase::cases())->filter(fn (RolBase $r): bool => in_array($permiso, permisosDelRol($r), true));

    expect($conElPermiso->map->value->values()->all())->toBe(['director_tecnico'])
        ->and(PersonalSanitario::esExclusivo($permiso))->toBeTrue();
})->with(['formulas.validar', 'maestro.clasificar', 'proveedores.autorizar', 'inventario.ajustar_control_especial', 'inventario.dar_de_baja', 'inventario.inventario_inicial']);

it('ningún otro permiso exige registro sanitario: se asignan y se usan sin él', function () {
    sembrarRolesYPermisos();
    $sinRegistro = User::factory()->deDrogueria(enDrogueria())->create();
    $otros = array_values(array_filter(
        array_map(fn (PermisoBase $p): string => $p->value, PermisoBase::cases()),
        fn (string $permiso): bool => ! in_array($permiso, ['formulas.validar', 'maestro.clasificar', 'proveedores.autorizar', 'inventario.ajustar_control_especial', 'inventario.dar_de_baja', 'inventario.inventario_inicial'], true),
    ));

    $sinRegistro->givePermissionTo($otros);

    foreach ($otros as $permiso) {
        expect($sinRegistro->fresh()->can($permiso))->toBeTrue("{$permiso} no debería exigir registro sanitario");
    }

    expect(fn () => $sinRegistro->givePermissionTo('maestro.clasificar'))->toThrow(RegistroSanitarioRequerido::class);
});

it('correrlo dos veces no duplica nada', function () {
    sembrarRolesYPermisos();
    $antes = [Rol::count(), Permiso::count(), DB::table('role_has_permissions')->count()];

    sembrarRolesYPermisos();

    expect([Rol::count(), Permiso::count(), DB::table('role_has_permissions')->count()])->toBe($antes);
});

it('los roles base los manda el código: devuelve lo que les quitaron y quita lo que les agregaron', function () {
    sembrarRolesYPermisos();
    $vendedor = Rol::findByName(RolBase::Vendedor->value);
    $vendedor->revokePermissionTo('mostrador.vender');
    $vendedor->givePermissionTo('usuarios.gestionar');

    sembrarRolesYPermisos();

    expect(permisosDelRol(RolBase::Vendedor))->toContain('mostrador.vender')
        ->not->toContain('usuarios.gestionar');
});

it('no falla en el despliegue si a un director técnico se le venció el registro', function () {
    $drogueria = enDrogueria();
    sembrarRolesYPermisos();

    $regente = User::factory()->deDrogueria($drogueria)->create();
    $registro = PersonalSanitario::factory()->for($regente, 'usuario')->create();
    $regente->assignRole(RolBase::DirectorTecnico);
    $registro->update(['vigencia_hasta' => now()->subDay()->toDateString()]);

    sembrarRolesYPermisos();

    expect(permisosDelRol(RolBase::DirectorTecnico))->toContain('formulas.validar')
        // RF02-04 sigue mandando en cada uso: con el registro vencido no valida.
        ->and($regente->fresh()->can('formulas.validar'))->toBeFalse();
});
