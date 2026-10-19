<?php

use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\Rol;
use App\Modules\Identidad\Models\User;
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\SinDrogueriaActual;
use Illuminate\Support\Facades\Auth;

/*
 * Iniciar sesión con la tenancy que falla cerrada (ADR-04).
 *
 * El proveedor de usuarios de Laravel consulta `users` con su global scope al
 * entrar (retrieveByCredentials) y en cada petición siguiente (retrieveById),
 * así que la droguería actual tiene que estar establecida antes de que nadie
 * pregunte por el usuario. Ese es el contrato del middleware que llegará con
 * la primera ruta; mientras tanto la establece enDrogueria(), como en el
 * resto de pruebas.
 */

beforeEach(function () {
    $this->norte = Drogueria::factory()->create();
    $this->sur = Drogueria::factory()->create();

    Rol::create(['name' => RolBase::Vendedor->value]);

    $this->vendedor = User::factory()->deDrogueria($this->norte)->create();
    $this->vendedor->assignRole(RolBase::Vendedor);

    $this->cliente = User::factory()->create();
});

/** Entre dos peticiones solo sobrevive la sesión: la droguería y el usuario resuelto se olvidan. */
function siguientePeticionEn(Drogueria $drogueria): void
{
    app()->forgetScopedInstances();
    Auth::forgetGuards();
    enDrogueria($drogueria);
}

it('el :dataset inicia sesión en la droguería y la petición siguiente lo reconoce', function (string $quien, string $credencial) {
    $usuario = $this->{$quien};
    enDrogueria($this->norte);

    expect(Auth::attempt([$credencial => $usuario->{$credencial}, 'password' => 'password']))->toBeTrue();

    siguientePeticionEn($this->norte);

    expect(Auth::user()?->is($usuario))->toBeTrue();
})->with([
    'vendedor con su correo' => ['vendedor', 'email'],
    'vendedor con su celular (RF01-03)' => ['vendedor', 'telefono'],
    'cliente con su correo' => ['cliente', 'email'],
]);

it('el vendedor conserva su rol al volver en la petición siguiente', function () {
    enDrogueria($this->norte);
    Auth::attempt(['email' => $this->vendedor->email, 'password' => 'password']);

    siguientePeticionEn($this->norte);

    expect(Auth::user()->hasRole(RolBase::Vendedor))->toBeTrue();
});

it('el vendedor de una droguería no puede iniciar sesión en otra: allí no existe', function () {
    enDrogueria($this->sur);

    expect(Auth::attempt(['email' => $this->vendedor->email, 'password' => 'password']))->toBeFalse()
        ->and(Auth::check())->toBeFalse();
});

it('una sesión abierta en una droguería no sirve en otra', function () {
    enDrogueria($this->norte);
    Auth::attempt(['email' => $this->vendedor->email, 'password' => 'password']);

    siguientePeticionEn($this->sur);

    expect(Auth::check())->toBeFalse();
});

it('sin droguería establecida, iniciar sesión falla cerrado en vez de buscar entre todas', function () {
    expect(fn () => Auth::attempt(['email' => $this->vendedor->email, 'password' => 'password']))
        ->toThrow(SinDrogueriaActual::class);

    expect(Auth::check())->toBeFalse();
});
