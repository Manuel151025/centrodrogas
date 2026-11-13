<?php

use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Identidad\Notifications\EnlaceParaCambiarClave;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;

/*
 * El ingreso del personal al panel con Fortify (HU-00b, ADR-13): quién entra,
 * el límite de intentos, la verificación en dos pasos obligatoria para quien
 * decide y la recuperación de contraseña sin revelar qué correos existen.
 *
 * Aquí no se llama a enDrogueria(): la droguería la pone, en cada petición,
 * el middleware del grupo web. Para eso hay una sola droguería activa.
 */

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    (new RolesYPermisosSeeder)->run();

    $this->personal = function (?RolBase $rol = null, array $atributos = []): User {
        $usuario = User::factory()->deDrogueria($this->drogueria)->create($atributos);
        if ($rol === RolBase::DirectorTecnico) {
            PersonalSanitario::factory()->for($usuario, 'usuario')->create();
        }
        if ($rol !== null) {
            $usuario->assignRole($rol->value);
        }

        return $usuario;
    };

    $this->vendedor = ($this->personal)(RolBase::Vendedor, ['email' => 'vendedor@centrodrogas.test']);
    $this->ingresar = fn (string $email, string $clave = 'password') => $this->post('/login', ['email' => $email, 'password' => $clave]);
});

/** El código que mostraría ahora mismo la aplicación del celular. */
function codigoDeDosPasos(User $usuario): string
{
    return app(Google2FA::class)->getCurrentOtp(decrypt($usuario->fresh()->two_factor_secret));
}

function conDosPasosConfirmados(User $usuario): User
{
    $usuario->forceFill([
        'two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['codigo-uno-de-recuperacion'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $usuario;
}

it('la pantalla de ingreso está en español y con el sistema de diseño', function () {
    $this->get('/login')->assertOk()->assertSee('Ingresar')->assertSee('Correo')->assertSee('¿Olvidaste tu contraseña?');
});

it('un vendedor activo entra al panel, con la sesión regenerada', function () {
    $this->get('/login');
    $antes = session()->getId();

    ($this->ingresar)('vendedor@centrodrogas.test')->assertRedirect('/panel');

    expect(session()->getId())->not->toBe($antes);
    $this->get('/panel')->assertOk()->assertSee('Hola, '.$this->vendedor->nombre);
});

it('el correo se acepta sin importar mayúsculas', function () {
    ($this->ingresar)('VENDEDOR@Centrodrogas.test')->assertRedirect('/panel');
});

it('no entra con :dataset, y el mensaje es el mismo en todos los casos', function (Closure $preparar) {
    $email = $preparar->call($this);

    ($this->ingresar)($email, $email === 'vendedor@centrodrogas.test' ? 'otra-clave' : 'password')
        ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos.']);

    $this->assertGuest();
})->with([
    'la contraseña equivocada' => [fn () => 'vendedor@centrodrogas.test'],
    'un correo que no existe' => [fn () => 'nadie@centrodrogas.test'],
    'una cuenta de cliente' => [fn () => User::factory()->create(['email' => 'cliente@correo.test'])->email],
    'una cuenta desactivada' => [fn () => ($this->personal)(RolBase::Vendedor, ['email' => 'inactivo@centrodrogas.test', 'activo' => false])->email],
    'personal de otra droguería' => [fn () => User::factory()->deDrogueria(Drogueria::factory()->create(['activa' => false]))->create(['email' => 'otra@centrodrogas.test'])->email],
]);

it('al sexto intento fallido en un minuto, espera (RF01-10)', function () {
    foreach (range(1, 5) as $intento) {
        ($this->ingresar)('vendedor@centrodrogas.test', 'mala-'.$intento)->assertSessionHasErrors('email');
    }

    ($this->ingresar)('vendedor@centrodrogas.test')->assertStatus(429);
    $this->assertGuest();
});

it('una variante del correo con tildes no entra ni esquiva el límite de intentos', function () {
    foreach (range(1, 5) as $intento) {
        ($this->ingresar)('vendedor@centrodrogas.test', 'mala-'.$intento);
    }

    // MySQL compara sin tildes: «vendédor@» encontraría la cuenta, pero solo vale el correo exacto.
    ($this->ingresar)('vendédor@centrodrogas.test')->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos.']);
    $this->assertGuest();
});

it('con muchas IP, la cuenta igual tiene un tope de intentos por minuto', function () {
    foreach (range(1, 20) as $intento) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$intento])->post('/login', ['email' => 'vendedor@centrodrogas.test', 'password' => 'mala']);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->post('/login', ['email' => 'vendedor@centrodrogas.test', 'password' => 'password'])->assertStatus(429);
    $this->assertGuest();
});

it('el bloqueo por intentos se ve en español', function () {
    foreach (range(1, 5) as $intento) {
        ($this->ingresar)('vendedor@centrodrogas.test', 'mala-'.$intento);
    }

    ($this->ingresar)('vendedor@centrodrogas.test')->assertStatus(429)->assertSee('Demasiados intentos')->assertDontSee('Too Many Requests');
});

it('«recordarme» no se acepta aunque llegue en la petición', function () {
    $this->post('/login', ['email' => 'vendedor@centrodrogas.test', 'password' => 'password', 'remember' => '1'])
        ->assertRedirect('/panel')
        ->assertCookieMissing(Auth::guard('web')->getRecallerName());

    expect($this->vendedor->fresh()->remember_token)->toBe($this->vendedor->remember_token);
});

it('una cuenta que se desactiva con la sesión abierta sale en la petición siguiente', function () {
    ($this->ingresar)('vendedor@centrodrogas.test');
    $this->get('/panel')->assertOk();

    $this->vendedor->forceFill(['activo' => false])->save();
    // En producción cada petición vuelve a cargar al usuario; en la prueba, el guard lo guarda.
    Auth::forgetGuards();

    $this->get('/panel')->assertRedirect('/login');
    $this->assertGuest();
});

it('una sesión de cliente no sirve en el panel', function () {
    $cliente = User::factory()->create();

    $this->actingAs($cliente)->get('/panel/seguridad')->assertRedirect('/login');
    $this->assertGuest();
});

it('los códigos de recuperación y el secreto no se pueden volver a pedir en JSON', function () {
    $administrador = conDosPasosConfirmados(($this->personal)(RolBase::Administrador));

    $this->actingAs($administrador)->withSession(['auth.password_confirmed_at' => time()]);

    $this->getJson('/user/two-factor-recovery-codes')->assertNotFound();
    $this->getJson('/user/two-factor-secret-key')->assertNotFound();
});

it('confirmar la contraseña tiene límite de intentos', function () {
    $this->actingAs($this->vendedor);

    foreach (range(1, 5) as $intento) {
        $this->post('/user/confirm-password', ['password' => 'mala-'.$intento])->assertSessionHasErrors('password');
    }

    $this->post('/user/confirm-password', ['password' => 'password'])->assertStatus(429);
});

it('el código de dos pasos tiene límite de intentos', function () {
    conDosPasosConfirmados(($this->personal)(RolBase::Administrador, ['email' => 'admin@centrodrogas.test']));
    ($this->ingresar)('admin@centrodrogas.test')->assertRedirect('/two-factor-challenge');

    foreach (range(1, 5) as $intento) {
        $this->post('/two-factor-challenge', ['code' => '00000'.$intento]);
    }

    $this->post('/two-factor-challenge', ['code' => '000000'])->assertStatus(429);
});

it('con un correo que no existe igual se verifica una contraseña: el tiempo no revela qué cuentas hay', function () {
    $hash = Hash::partialMock();
    $hash->shouldReceive('check')->once()->andReturnFalse();

    ($this->ingresar)('nadie@centrodrogas.test')->assertSessionHasErrors('email');
});

it('cambiar la contraseña cierra las demás sesiones abiertas', function () {
    ($this->ingresar)('vendedor@centrodrogas.test');
    $this->get('/panel')->assertOk();

    $this->vendedor->forceFill(['password' => 'otra frase larga y segura'])->save();
    Auth::forgetGuards();

    $this->get('/panel')->assertRedirect('/login');
    $this->assertGuest();
});

it('cada ingreso queda en la bitácora', function () {
    ($this->ingresar)('vendedor@centrodrogas.test')->assertRedirect('/panel');

    expect(RegistroAuditoria::query()->where('accion', 'usuario.ingreso')->sole()->user_id)->toBe($this->vendedor->id);
});

it('sin sesión, el panel manda a ingresar', function () {
    $this->get('/panel')->assertRedirect('/login');
});

it('sin una droguería activa, o con dos, el sitio falla cerrado en vez de adivinar', function (int $activas) {
    $this->drogueria->forceFill(['activa' => $activas > 0])->save();
    if ($activas === 2) {
        Drogueria::factory()->create(['activa' => true]);
    }

    $this->get('/login')->assertServerError();
})->with(['ninguna' => 0, 'dos' => 2]);

it('salir cierra la sesión', function () {
    $this->actingAs($this->vendedor)->post('/logout')->assertRedirect('/');

    $this->assertGuest();
});

// --- Dos pasos ----------------------------------------------------------------

it('el :dataset sin dos pasos solo llega a configurarlos; el vendedor no los necesita', function (RolBase $rol) {
    $usuario = ($this->personal)($rol);

    $this->actingAs($usuario)->get('/panel')->assertRedirect('/panel/seguridad');
    $this->actingAs($usuario)->get('/panel/seguridad')->assertOk()->assertSee('Obligatoria para tu cuenta');

    $this->actingAs($this->vendedor)->get('/panel')->assertOk();
})->with([
    'administrador' => [RolBase::Administrador],
    'regente' => [RolBase::DirectorTecnico],
]);

it('con los dos pasos activos, la contraseña sola no basta: pide el código', function () {
    $administrador = conDosPasosConfirmados(($this->personal)(RolBase::Administrador, ['email' => 'admin@centrodrogas.test']));

    ($this->ingresar)('admin@centrodrogas.test')->assertRedirect('/two-factor-challenge');
    $this->assertGuest();

    $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post('/two-factor-challenge', ['code' => codigoDeDosPasos($administrador)])->assertRedirect('/panel');
    $this->assertAuthenticatedAs($administrador);
    $this->get('/panel')->assertOk();
});

it('configurar los dos pasos: activar, confirmar con el código, ver los códigos una vez y quedar en la bitácora', function () {
    $administrador = ($this->personal)(RolBase::Administrador);
    $this->actingAs($administrador)->withSession(['auth.password_confirmed_at' => time()]);

    $this->post('/user/two-factor-authentication')->assertRedirect();
    $this->get('/panel/seguridad')->assertOk()->assertSee('Escanea este código')->assertSee('<svg', false);

    $this->post('/user/confirmed-two-factor-authentication', ['code' => codigoDeDosPasos($administrador)])->assertRedirect();

    $codigos = $administrador->fresh()->recoveryCodes();
    $this->get('/panel/seguridad')->assertOk()->assertSee('Activa')->assertSee($codigos[0]);
    $this->get('/panel/seguridad')->assertDontSee($codigos[0]);

    expect($administrador->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue()
        ->and(RegistroAuditoria::query()->where('accion', 'usuario.dos_pasos_activados')->sole()->modelo_id)->toBe((string) $administrador->id);

    $this->get('/panel')->assertOk();
});

it('los secretos de los dos pasos no salen al serializar al usuario', function () {
    $administrador = conDosPasosConfirmados(($this->personal)(RolBase::Administrador));

    expect($administrador->toArray())->not->toHaveKeys(['two_factor_secret', 'two_factor_recovery_codes']);
});

// --- Recuperar la contraseña ----------------------------------------------------

it('pedir el enlace responde igual exista o no el correo, y solo lo envía si existe', function () {
    Notification::fake();
    $mensaje = 'Si el correo está registrado, te enviamos un enlace para crear una contraseña nueva.';

    $this->from('/forgot-password')->post('/forgot-password', ['email' => 'vendedor@centrodrogas.test'])
        ->assertRedirect('/forgot-password')->assertSessionHas('status', $mensaje)->assertSessionHasNoErrors();
    $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nadie@centrodrogas.test'])
        ->assertRedirect('/forgot-password')->assertSessionHas('status', $mensaje)->assertSessionHasNoErrors();

    Notification::assertSentTo($this->vendedor, EnlaceParaCambiarClave::class);
    Notification::assertCount(1);
});

it('a un cliente o a una cuenta desactivada no le llega el enlace, y la respuesta es la misma', function () {
    Notification::fake();
    $cliente = User::factory()->create(['email' => 'cliente@correo.test']);
    $inactivo = ($this->personal)(RolBase::Vendedor, ['email' => 'inactivo@centrodrogas.test', 'activo' => false]);

    foreach (['cliente@correo.test', 'inactivo@centrodrogas.test'] as $email) {
        $this->from('/forgot-password')->post('/forgot-password', ['email' => $email])
            ->assertSessionHas('status', 'Si el correo está registrado, te enviamos un enlace para crear una contraseña nueva.');
    }

    Notification::assertNothingSent();
});

it('el enlace sale por la cola', function () {
    expect(new EnlaceParaCambiarClave('token'))->toBeInstanceOf(ShouldQueue::class);
});

it('cambiar la contraseña con un enlace que no sirve responde igual exista o no el correo', function () {
    $mensaje = 'El enlace para cambiar la contraseña ya no sirve: pide uno nuevo.';
    $datos = fn (string $email) => ['token' => 'inventado', 'email' => $email, 'password' => 'una frase larga y segura', 'password_confirmation' => 'una frase larga y segura'];

    $this->post('/reset-password', $datos('vendedor@centrodrogas.test'))->assertSessionHasErrors(['email' => $mensaje]);
    $this->post('/reset-password', $datos('nadie@centrodrogas.test'))->assertSessionHasErrors(['email' => $mensaje]);
});

it('la contraseña nueva exige 12 caracteres, con el mensaje en español', function () {
    $token = app('auth.password.broker')->createToken($this->vendedor);

    $this->post('/reset-password', ['token' => $token, 'email' => 'vendedor@centrodrogas.test', 'password' => 'corta', 'password_confirmation' => 'corta'])
        ->assertSessionHasErrors(['password' => 'La contraseña tiene que tener al menos 12 caracteres.']);

    $this->post('/reset-password', ['token' => $token, 'email' => 'vendedor@centrodrogas.test', 'password' => 'una frase larga y segura', 'password_confirmation' => 'una frase larga y segura'])
        ->assertRedirect('/login');

    ($this->ingresar)('vendedor@centrodrogas.test', 'una frase larga y segura')->assertRedirect('/panel');
});
