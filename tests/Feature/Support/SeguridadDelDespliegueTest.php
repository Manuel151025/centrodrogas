<?php

use App\Support\Tenancy\Drogueria;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\ViewException;
use Symfony\Component\Process\Process;

/*
 * Lo que el doc 03 pedía «antes del primer despliegue»: un error de base de
 * datos no deja datos personales en el log, y toda respuesta lleva sus
 * cabeceras de seguridad y no se indexa mientras la tienda no abra.
 */

beforeEach(function () {
    $this->drogueria = enDrogueria(Drogueria::factory()->create(['activa' => true]));
});

it('un error de base de datos queda en el log sin los valores ni el texto de MySQL', function () {
    DB::table('droguerias')->where('id', $this->drogueria->id)->update(['nit' => '900123456']);
    Log::spy();

    try {
        // Un NIT repetido: MySQL dice «Duplicate entry '900123456' for key …», con el valor.
        DB::table('droguerias')->insert(['nombre' => 'Otra', 'razon_social' => 'Otra S.A.S.', 'nit' => '900123456', 'email' => 'ana.perez@correo.com']);
    } catch (QueryException $error) {
        report($error);
    }

    Log::shouldHaveReceived('error')->once()->withArgs(function (string $mensaje, array $contexto): bool {
        $todo = $mensaje.json_encode($contexto);

        return $mensaje === 'Error de base de datos'
            && str_contains($contexto['sql'], 'insert into `droguerias`')
            && $contexto['sqlstate'] === '23000'
            && $contexto['codigo_mysql'] === 1062
            && ! str_contains($todo, 'ana.perez')
            && ! str_contains($todo, '900123456')
            && ! str_contains($todo, 'Duplicate entry');
    });
});

it('toda respuesta lleva las cabeceras de seguridad y, mientras la tienda no abra, no se indexa', function () {
    $respuesta = $this->get('/up');

    $respuesta->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'")
        ->assertHeader('Permissions-Policy', 'camera=(), geolocation=(), microphone=(self)')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        // Sin HTTPS no se promete HTTPS.
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('por HTTPS se envía HSTS; cuando la tienda abra, se puede indexar', function () {
    config(['app.indexable' => true]);

    $this->get('https://localhost/up')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
        ->assertHeaderMissing('X-Robots-Tag');
});

it('robots.txt no deja indexar nada todavía', function () {
    expect(file_get_contents(public_path('robots.txt')))->toContain("User-agent: *\nDisallow: /\n");
});

it('también cuando la consulta falla dentro de una vista: llega envuelta y su mensaje repite los valores', function () {
    Log::spy();

    try {
        Blade::render("{{ DB::table('tabla_que_no_existe')->where('correo', 'ana.perez@correo.com')->count() }}");
    } catch (Throwable $error) {
        expect($error)->not->toBeInstanceOf(QueryException::class);
        report($error);
    }

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $mensaje, array $contexto): bool => $mensaje === 'Error de base de datos'
        && $contexto['envuelta_en'] === ViewException::class
        && ! str_contains(json_encode($contexto), 'ana.perez'));
});

it('sin correo configurado, no se ofrece recuperar la contraseña por correo', function (string $correo, bool $ofrece) {
    $proceso = new Process(
        [PHP_BINARY, 'artisan', 'route:list', '--name=password.request', '--json'],
        base_path(),
        ['MAIL_MAILER' => $correo, 'APP_ENV' => 'testing'],
    );
    $proceso->run();

    expect(str_contains($proceso->getOutput(), 'password.request'))->toBe($ofrece);
})->with([
    'correo al log' => ['log', false],
    'correo de verdad' => ['smtp', true],
]);
