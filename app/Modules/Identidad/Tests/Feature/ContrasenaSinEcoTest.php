<?php

use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Models\User;
use App\Support\Tenancy\Drogueria;
use Illuminate\Console\OutputStyle;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Question\Question;

/*
 * La contraseña se pide sin eco (doc 07, deuda #12). `expectsQuestion` no
 * distingue `secret()` de `ask()`: las dos preguntas «pasan». Las dos van por
 * `OutputStyle::askQuestion()`, y la de `secret()` va oculta
 * (`Question::isHidden()`). Aquí la salida del comando es una que anota cada
 * pregunta y si iba oculta, y la prueba exige que la contraseña lo fuera.
 */

/** Corre el comando con una salida que anota cada pregunta; devuelve [pregunta, oculta]. */
function preguntasDe(string $comando, array $opciones): array
{
    $anotadas = new ArrayObject;
    app()->bind(OutputStyle::class, fn ($app, array $parametros) => new class($parametros['input'], $parametros['output'], $anotadas) extends OutputStyle
    {
        public function __construct($input, $output, private ArrayObject $anotadas)
        {
            parent::__construct($input, $output);
        }

        public function askQuestion(Question $pregunta): mixed
        {
            $this->anotadas[] = [$pregunta->getQuestion(), $pregunta->isHidden()];

            return $pregunta->isHidden() ? 'una-contrasena-muy-larga' : 'dato';
        }
    });

    app(Kernel::class)->call($comando, $opciones);

    return $anotadas->getArrayCopy();
}

beforeEach(function () {
    $this->drogueria = enDrogueria(Drogueria::factory()->create(['activa' => true]));
    (new RolesYPermisosSeeder)->run();
});

it('crear el administrador pide las dos contraseñas ocultas, sin eco', function () {
    $preguntas = preguntasDe('identidad:crear-administrador', ['--email' => 'admin@centrodrogas.test', '--nombre' => 'Ana', '--apellidos' => 'Pérez']);

    $deContrasena = array_values(array_filter($preguntas, fn (array $p) => str_contains(mb_strtolower($p[0]), 'contraseña')));
    expect($deContrasena)->toHaveCount(2)
        ->and(array_column($deContrasena, 1))->toBe([true, true])
        ->and(User::query()->where('email', 'admin@centrodrogas.test')->exists())->toBeTrue();
});

it('restablecer la contraseña la pide dos veces oculta, sin eco', function () {
    User::factory()->deDrogueria($this->drogueria)->create(['email' => 'regente@centrodrogas.test']);

    $preguntas = preguntasDe('identidad:restablecer-contrasena', ['--email' => 'regente@centrodrogas.test']);

    $deContrasena = array_values(array_filter($preguntas, fn (array $p) => str_contains(mb_strtolower($p[0]), 'contraseña')));
    expect($deContrasena)->toHaveCount(2)
        ->and(array_column($deContrasena, 1))->toBe([true, true]);
});
