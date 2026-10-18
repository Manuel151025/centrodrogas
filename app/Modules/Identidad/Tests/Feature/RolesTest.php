<?php

use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\Permiso;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\Rol;
use App\Modules\Identidad\Models\User;
use Spatie\Permission\PermissionRegistrar;

it('RF02-01: los roles base son cliente, vendedor, director_tecnico, domiciliario y administrador', function () {
    expect(array_column(RolBase::cases(), 'value'))
        ->toBe(['cliente', 'vendedor', 'director_tecnico', 'domiciliario', 'administrador']);
});

it('spatie/permission usa los modelos del módulo, que llevan la guarda de RF02-04', function () {
    $registrar = app(PermissionRegistrar::class);

    expect($registrar->getRoleClass())->toBe(Rol::class)
        ->and($registrar->getPermissionClass())->toBe(Permiso::class)
        ->and(config('auth.providers.users.model'))->toBe(User::class);
});

it('RF02-03: el propietario puede ser administrador, director técnico y vendedor a la vez', function () {
    $drogueria = enDrogueria();
    Permiso::create(['name' => 'formulas.validar']);

    foreach (RolBase::cases() as $rol) {
        Rol::create(['name' => $rol->value]);
    }

    Rol::findByName(RolBase::DirectorTecnico->value)->givePermissionTo('formulas.validar');

    $propietario = User::factory()->deDrogueria($drogueria)->create();
    PersonalSanitario::factory()->for($propietario, 'usuario')->create();

    $propietario->assignRole(RolBase::Administrador, RolBase::DirectorTecnico, RolBase::Vendedor);

    expect($propietario->fresh()->getRoleNames()->sort()->values()->all())
        ->toBe(['administrador', 'director_tecnico', 'vendedor'])
        ->and($propietario->fresh()->can('formulas.validar'))->toBeTrue();
});
