<?php

use App\Modules\Identidad\Actions\RestablecerContrasena;
use App\Modules\Identidad\Exceptions\RestablecimientoRechazado;
use App\Modules\Identidad\Models\User;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
 * Restablecer la contraseña desde la terminal (doc 11): mientras no haya
 * correo, la recuperación por enlace está apagada y así se vuelve a entrar.
 */

beforeEach(function () {
    $this->drogueria = enDrogueria(Drogueria::factory()->create(['activa' => true]));
    $this->usuario = User::factory()->deDrogueria($this->drogueria)->create(['email' => 'regente@centrodrogas.test']);
    DB::table('sessions')->insert(['id' => 'sesion-vieja', 'user_id' => $this->usuario->id, 'payload' => '', 'last_activity' => now()->timestamp]);
});

it('pone la contraseña nueva como hash, cierra las sesiones abiertas y deja constancia sin la contraseña', function () {
    app(RestablecerContrasena::class)->handle($this->drogueria->id, ' Regente@Centrodrogas.test ', 'una-contrasena-nueva-larga');

    $registro = RegistroAuditoria::query()->where('accion', 'usuario.contrasena_restablecida')->sole();
    expect(Hash::check('una-contrasena-nueva-larga', $this->usuario->fresh()->password))->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $this->usuario->id)->count())->toBe(0)
        ->and([$registro->modelo, (int) $registro->modelo_id, $registro->user_id])->toBe(['user', $this->usuario->id, null])
        ->and(json_encode($registro->despues_json))->not->toContain('una-contrasena');
});

it('rechaza una contraseña corta o un correo que no es de la droguería, sin cambiar nada', function () {
    $otra = Drogueria::factory()->create();
    $ajeno = User::factory()->deDrogueria($otra)->create(['email' => 'ajeno@otra.test']);
    $antes = $this->usuario->fresh()->password;

    expect(fn () => app(RestablecerContrasena::class)->handle($this->drogueria->id, 'regente@centrodrogas.test', 'corta'))->toThrow(RestablecimientoRechazado::class, 'al menos 12')
        ->and(fn () => app(RestablecerContrasena::class)->handle($this->drogueria->id, 'ajeno@otra.test', 'una-contrasena-nueva-larga'))->toThrow(RestablecimientoRechazado::class, 'No hay ninguna cuenta');
    expect($this->usuario->fresh()->password)->toBe($antes)
        ->and(DB::table('sessions')->where('user_id', $this->usuario->id)->count())->toBe(1)
        ->and(Hash::check('una-contrasena-nueva-larga', $ajeno->fresh()->password))->toBeFalse();
});

it('desde la terminal: pide la contraseña dos veces sin eco', function () {
    $this->artisan('identidad:restablecer-contrasena', ['--email' => 'regente@centrodrogas.test'])
        ->expectsQuestion('Contraseña nueva (mínimo 12 caracteres, no se muestra)', 'una-contrasena-nueva-larga')
        ->expectsQuestion('Repite la contraseña', 'una-contrasena-nueva-larga')
        ->expectsOutputToContain('Contraseña cambiada')
        ->assertSuccessful();

    expect(Hash::check('una-contrasena-nueva-larga', $this->usuario->fresh()->password))->toBeTrue();
});

it('desde la terminal: si no coinciden, no cambia nada', function () {
    $antes = $this->usuario->fresh()->password;

    $this->artisan('identidad:restablecer-contrasena', ['--email' => 'regente@centrodrogas.test'])
        ->expectsQuestion('Contraseña nueva (mínimo 12 caracteres, no se muestra)', 'una-contrasena-nueva-larga')
        ->expectsQuestion('Repite la contraseña', 'otra-contrasena-distinta')
        ->expectsOutputToContain('no coinciden')
        ->assertFailed();

    expect($this->usuario->fresh()->password)->toBe($antes);
});

it('sin terminal interactiva se niega, en vez de pedir la contraseña con eco', function () {
    $this->artisan('identidad:restablecer-contrasena', ['--email' => 'regente@centrodrogas.test', '--no-interaction' => true])
        ->expectsOutputToContain('terminal interactiva')
        ->assertFailed();
});
