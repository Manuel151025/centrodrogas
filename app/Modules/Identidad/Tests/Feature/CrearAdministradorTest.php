<?php

use App\Modules\Identidad\Actions\CrearAdministrador;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Exceptions\AdministradorRechazado;
use App\Modules\Identidad\Models\Rol;
use App\Modules\Identidad\Models\User;
use App\Support\Tenancy\Drogueria;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
 * La cuenta del administrador: la crea una persona con un comando, sin que la
 * contraseña pase por el repositorio, el entorno, la salida ni los logs.
 */

const CONTRASENA_DEL_ADMINISTRADOR = 'una-clave-larga-de-prueba';

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create(['nit' => '900000000-1']);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->crear = fn (array $cambios = []): User => app(CrearAdministrador::class)->handle(...array_merge([
        'drogueriaId' => $this->drogueria->id,
        'nombre' => 'Ana',
        'apellidos' => 'Rojas',
        'email' => 'admin@centrodrogas.test',
        'contrasena' => CONTRASENA_DEL_ADMINISTRADOR,
    ], $cambios));

    $this->comando = fn (array $opciones = []) => $this->artisan('identidad:crear-administrador', array_merge(
        ['--email' => 'admin@centrodrogas.test', '--nombre' => 'Ana', '--apellidos' => 'Rojas'],
        $opciones,
    ));
});

it('crea al administrador en su droguería, como administrador y vendedor, sin formulas.validar', function () {
    $admin = ($this->crear)()->fresh();

    expect($admin->drogueria_id)->toBe($this->drogueria->id)
        ->and($admin->getRoleNames()->sort()->values()->all())->toBe(['administrador', 'vendedor'])
        ->and($admin->can('usuarios.gestionar'))->toBeTrue()
        ->and($admin->can('formulas.validar'))->toBeFalse();
});

it('guarda la contraseña solo como hash', function () {
    $admin = ($this->crear)();

    $guardada = DB::table('users')->where('id', $admin->id)->value('password');

    expect($guardada)->not->toBe(CONTRASENA_DEL_ADMINISTRADOR)
        ->and(Hash::check(CONTRASENA_DEL_ADMINISTRADOR, $guardada))->toBeTrue();
});

it('la contraseña no aparece en la traza de una excepción, aunque PHP muestre los argumentos', function () {
    $antes = ini_set('zend.exception_ignore_args', '0');

    try {
        // Una droguería que no existe hace fallar la clave foránea dentro de la acción.
        ($this->crear)(['drogueriaId' => 999_999]);
        $this->fail('Se esperaba una excepción.');
    } catch (Throwable $e) {
        expect($e->getTraceAsString())->not->toContain(substr(CONTRASENA_DEL_ADMINISTRADOR, 0, 10))
            ->and($e->getTraceAsString())->toContain('SensitiveParameterValue');
    } finally {
        ini_set('zend.exception_ignore_args', (string) $antes);
    }
});

it('acepta una contraseña de 12 caracteres y rechaza una de 11', function () {
    expect(fn () => ($this->crear)(['contrasena' => str_repeat('a', 11)]))->toThrow(AdministradorRechazado::class);
    expect(User::withoutGlobalScopes()->count())->toBe(0);

    expect(($this->crear)(['contrasena' => str_repeat('a', 12)])->exists)->toBeTrue();
});

it('rechaza datos inválidos antes de tocar la base: :dataset', function (array $cambios) {
    expect(fn () => ($this->crear)($cambios))->toThrow(AdministradorRechazado::class);

    expect(User::withoutGlobalScopes()->count())->toBe(0);
})->with([
    'correo vacío' => [['email' => '   ']],
    'correo sin arroba' => [['email' => 'admin.centrodrogas.test']],
    'nombre vacío' => [['nombre' => '']],
    'nombre de más de 100 caracteres' => [['nombre' => str_repeat('A', 101)]],
    'apellidos vacíos' => [['apellidos' => ' ']],
]);

it('nunca cambia una cuenta existente: la de :dataset', function (string $cual) {
    $cuenta = match ($cual) {
        'un cliente' => User::factory()->create(),
        'una cuenta borrada' => tap(User::factory()->create())->delete(),
        'personal de otra droguería' => User::factory()->deDrogueria(Drogueria::factory()->create())->create(),
    };

    expect(fn () => ($this->crear)(['email' => $cuenta->email, 'adicional' => true]))->toThrow(AdministradorRechazado::class);

    expect(Hash::check('password', DB::table('users')->where('id', $cuenta->id)->value('password')))->toBeTrue();
})->with(['un cliente', 'una cuenta borrada', 'personal de otra droguería']);

it('si la droguería ya tiene administrador se niega, salvo que se pida uno adicional', function () {
    ($this->crear)();

    expect(fn () => ($this->crear)(['email' => 'otro@centrodrogas.test']))->toThrow(AdministradorRechazado::class);

    expect(($this->crear)(['email' => 'otro@centrodrogas.test', 'adicional' => true])->exists)->toBeTrue();
});

it('sin los roles base se niega y no crea nada', function () {
    Rol::where('name', 'administrador')->delete();

    expect(fn () => ($this->crear)())->toThrow(AdministradorRechazado::class);

    expect(User::withoutGlobalScopes()->count())->toBe(0);
});

it('el comando pide la contraseña dos veces, no la escribe en la salida, y funciona sin droguería establecida', function () {
    app()->forgetScopedInstances();

    ($this->comando)()
        ->expectsQuestion('Contraseña (mínimo 12 caracteres, no se muestra)', CONTRASENA_DEL_ADMINISTRADOR)
        ->expectsQuestion('Repite la contraseña', CONTRASENA_DEL_ADMINISTRADOR)
        ->doesntExpectOutputToContain(CONTRASENA_DEL_ADMINISTRADOR)
        ->assertSuccessful();

    expect(User::withoutGlobalScopes()->where('email', 'admin@centrodrogas.test')->sole()->drogueria_id)->toBe($this->drogueria->id);
});

it('el comando no crea nada si las dos contraseñas no coinciden', function () {
    ($this->comando)()
        ->expectsQuestion('Contraseña (mínimo 12 caracteres, no se muestra)', CONTRASENA_DEL_ADMINISTRADOR)
        ->expectsQuestion('Repite la contraseña', 'otra-cosa-distinta-larga')
        ->assertFailed();

    expect(User::withoutGlobalScopes()->count())->toBe(0);
});

it('el comando se niega sin terminal interactiva, en vez de pedir la contraseña con eco', function () {
    ($this->comando)(['--no-interaction' => true])
        ->expectsOutputToContain('terminal interactiva')
        ->assertFailed();

    expect(User::withoutGlobalScopes()->count())->toBe(0);
});

it('el comando exige elegir la droguería cuando hay varias activas, e ignora las inactivas', function () {
    Drogueria::factory()->create(['nit' => '900000000-2']);
    ($this->comando)()->assertFailed();

    Drogueria::where('nit', '900000000-2')->update(['activa' => false]);
    ($this->comando)()
        ->expectsQuestion('Contraseña (mínimo 12 caracteres, no se muestra)', CONTRASENA_DEL_ADMINISTRADOR)
        ->expectsQuestion('Repite la contraseña', CONTRASENA_DEL_ADMINISTRADOR)
        ->assertSuccessful();
});

it('el comando elige por NIT', function () {
    $otra = Drogueria::factory()->create(['nit' => '900000000-2']);

    ($this->comando)(['--nit' => '900000000-2'])
        ->expectsQuestion('Contraseña (mínimo 12 caracteres, no se muestra)', CONTRASENA_DEL_ADMINISTRADOR)
        ->expectsQuestion('Repite la contraseña', CONTRASENA_DEL_ADMINISTRADOR)
        ->assertSuccessful();

    expect(User::withoutGlobalScopes()->where('email', 'admin@centrodrogas.test')->sole()->drogueria_id)->toBe($otra->id);
});
