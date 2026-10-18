<?php

use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Exceptions\RegistroSanitarioRequerido;
use App\Modules\Identidad\Models\Permiso;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\Rol;
use App\Modules\Identidad\Models\User;
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\DrogueriaActual;
use Carbon\CarbonImmutable;

/*
 * RF02-04: el permiso formulas.validar solo puede asignarse a un usuario con
 * registro sanitario vigente (R09). Se verifica al asignar y en cada uso.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-18 10:00'));
    enDrogueria();

    Permiso::create(['name' => 'formulas.validar']);
    Permiso::create(['name' => 'productos.crear']);
    Rol::create(['name' => RolBase::DirectorTecnico->value])->givePermissionTo('formulas.validar');
    Rol::create(['name' => RolBase::Vendedor->value])->givePermissionTo('productos.crear');
});

/** Personal de la droguería actual, con su registro sanitario en el estado pedido. */
function personalConRegistro(string $registro): User
{
    $usuario = User::factory()->create(['drogueria_id' => app(DrogueriaActual::class)->id()]);
    $fabrica = PersonalSanitario::factory()->for($usuario, 'usuario');

    match ($registro) {
        'vigente' => $fabrica->create(),
        'vencido' => $fabrica->vencido()->create(),
        'desactivado' => $fabrica->inactivo()->create(),
        'sin registro' => null,
    };

    return $usuario;
}

dataset('formas de recibir formulas.validar', [
    'directo, con givePermissionTo' => ['givePermissionTo', 'formulas.validar'],
    'directo, con syncPermissions' => ['syncPermissions', ['formulas.validar']],
    'por el rol director_tecnico, con assignRole' => ['assignRole', RolBase::DirectorTecnico],
    'por el rol director_tecnico, con syncRoles' => ['syncRoles', [RolBase::DirectorTecnico]],
]);

describe('al asignar', function () {
    it('se otorga a quien tiene registro sanitario vigente', function (string $metodo, mixed $argumento) {
        $regente = personalConRegistro('vigente');

        $regente->{$metodo}($argumento);

        expect($regente->fresh()->can('formulas.validar'))->toBeTrue();
    })->with('formas de recibir formulas.validar');

    it('se rechaza si el registro está vencido, y no queda asignado', function (string $metodo, mixed $argumento) {
        $usuario = personalConRegistro('vencido');

        expect(fn () => $usuario->{$metodo}($argumento))->toThrow(RegistroSanitarioRequerido::class)
            ->and($usuario->fresh()->getAllPermissions()->pluck('name'))->not->toContain('formulas.validar');
    })->with('formas de recibir formulas.validar');

    it('se rechaza si no tiene registro sanitario, y no queda asignado', function (string $metodo, mixed $argumento) {
        $usuario = personalConRegistro('sin registro');

        expect(fn () => $usuario->{$metodo}($argumento))->toThrow(RegistroSanitarioRequerido::class)
            ->and($usuario->fresh()->getAllPermissions()->pluck('name'))->not->toContain('formulas.validar');
    })->with('formas de recibir formulas.validar');

    it('se rechaza si el registro está desactivado', function (string $metodo, mixed $argumento) {
        $usuario = personalConRegistro('desactivado');

        expect(fn () => $usuario->{$metodo}($argumento))->toThrow(RegistroSanitarioRequerido::class);
    })->with('formas de recibir formulas.validar');

    it('un rechazo al sincronizar roles no le quita los roles que ya tenía', function () {
        $vendedor = personalConRegistro('sin registro');
        $vendedor->assignRole(RolBase::Vendedor);

        expect(fn () => $vendedor->syncRoles([RolBase::Vendedor, RolBase::DirectorTecnico]))
            ->toThrow(RegistroSanitarioRequerido::class)
            ->and($vendedor->fresh()->getRoleNames()->all())->toBe([RolBase::Vendedor->value]);
    });

    it('un rechazo al sincronizar permisos no le quita los permisos que ya tenía', function () {
        $vendedor = personalConRegistro('sin registro');
        $vendedor->givePermissionTo('productos.crear');

        expect(fn () => $vendedor->syncPermissions(['productos.crear', 'formulas.validar']))
            ->toThrow(RegistroSanitarioRequerido::class)
            ->and($vendedor->fresh()->getDirectPermissions()->pluck('name')->all())->toBe(['productos.crear']);
    });

    it('los demás permisos y roles no exigen registro sanitario', function () {
        $vendedor = personalConRegistro('sin registro');

        $vendedor->assignRole(RolBase::Vendedor);

        expect($vendedor->fresh()->can('productos.crear'))->toBeTrue();
    });
});

describe('en cada uso', function () {
    it('deja de poder validar el día siguiente al vencimiento, sin tocar la asignación', function () {
        $regente = personalConRegistro('sin registro');
        PersonalSanitario::factory()->for($regente, 'usuario')->vigenteHasta('2026-10-20')->create();
        $regente->assignRole(RolBase::DirectorTecnico);

        $this->travelTo(CarbonImmutable::parse('2026-10-20 23:59'));
        expect($regente->fresh()->can('formulas.validar'))->toBeTrue();

        $this->travelTo(CarbonImmutable::parse('2026-10-21 00:00'));
        expect($regente->fresh()->can('formulas.validar'))->toBeFalse()
            ->and($regente->fresh()->hasPermissionTo('formulas.validar'))->toBeFalse()
            ->and($regente->fresh()->hasRole(RolBase::DirectorTecnico))->toBeTrue();
    });

    it('lo recupera al renovar el registro, sin volver a asignar nada', function () {
        $regente = personalConRegistro('vigente');
        $regente->assignRole(RolBase::DirectorTecnico);

        $this->travelTo(CarbonImmutable::parse('2028-01-01 08:00'));
        expect($regente->fresh()->can('formulas.validar'))->toBeFalse();

        PersonalSanitario::factory()->for($regente, 'usuario')->create();
        expect($regente->fresh()->can('formulas.validar'))->toBeTrue();
    });

    it('el último día de vigencia se cuenta en hora de Colombia', function () {
        $regente = personalConRegistro('sin registro');
        PersonalSanitario::factory()->for($regente, 'usuario')->vigenteHasta('2026-10-18')->create();
        $regente->assignRole(RolBase::DirectorTecnico);

        // 10 p. m. en Florencia son las 3 a. m. del día siguiente en UTC.
        $this->travelTo(CarbonImmutable::parse('2026-10-18 22:00', 'America/Bogota'));

        expect($regente->fresh()->can('formulas.validar'))->toBeTrue();
    });

    it('deja de poder validar si se desactiva su registro', function () {
        $regente = personalConRegistro('vigente');
        $regente->assignRole(RolBase::DirectorTecnico);

        $regente->registrosSanitarios()->update(['activo' => false]);

        expect($regente->fresh()->can('formulas.validar'))->toBeFalse();
    });
});

describe('por el lado del rol o del permiso', function () {
    it('un rol no recibe formulas.validar si alguno de sus miembros no tiene registro vigente, y conserva lo que tenía', function (string $metodo) {
        personalConRegistro('vigente')->assignRole(RolBase::Vendedor);
        personalConRegistro('sin registro')->assignRole(RolBase::Vendedor);
        $vendedores = Rol::findByName(RolBase::Vendedor->value);

        expect(fn () => $vendedores->{$metodo}(['productos.crear', 'formulas.validar']))->toThrow(RegistroSanitarioRequerido::class)
            ->and($vendedores->fresh()->permissions->pluck('name')->all())->toBe(['productos.crear']);
    })->with(['givePermissionTo', 'syncPermissions']);

    it('cuenta también a los miembros que trabajan en otra droguería', function () {
        User::factory()->deDrogueria(Drogueria::factory()->create())->create()->assignRole(RolBase::Vendedor);

        expect(fn () => Rol::findByName(RolBase::Vendedor->value)->givePermissionTo('formulas.validar'))
            ->toThrow(RegistroSanitarioRequerido::class);
    });

    it('formulas.validar no se asigna a un rol si alguno de sus miembros no tiene registro vigente, y conserva sus roles', function (string $metodo) {
        personalConRegistro('sin registro')->assignRole(RolBase::Vendedor);
        $validar = Permiso::findByName('formulas.validar');

        expect(fn () => $validar->{$metodo}([RolBase::DirectorTecnico, RolBase::Vendedor]))->toThrow(RegistroSanitarioRequerido::class)
            ->and($validar->fresh()->roles->pluck('name')->all())->toBe([RolBase::DirectorTecnico->value]);
    })->with(['assignRole', 'syncRoles']);

    it('un rol cuyos miembros tienen todos registro vigente sí lo recibe', function () {
        personalConRegistro('vigente')->assignRole(RolBase::Vendedor);

        Rol::findByName(RolBase::Vendedor->value)->givePermissionTo('formulas.validar');

        expect(Rol::findByName(RolBase::Vendedor->value)->hasPermissionTo('formulas.validar'))->toBeTrue();
    });
});
