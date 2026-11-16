<?php

use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\User;
use App\Support\Tenancy\Drogueria;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
 * Crear productos no farmacéuticos con el mismo nombre a la vez (HU-04.2),
 * con procesos PHP reales. El que pierde la carrera choca con el índice
 * `productos_slug_vigente_unico` y reintenta en una transacción nueva, que ya
 * ve el slug del otro: tiene que quedar numerado, no fallar. Dentro de la
 * transacción de una prueba normal eso no se puede ver.
 */

afterEach(fn () => $this->truncateTablesForAllConnections());

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create();
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();
    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);
    $this->categoria = Categoria::factory()->create(['slug' => 'panales', 'activa' => true]);

    $this->entorno = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'DB_URL' => ''];
    $this->deadlocks = fn (): int => (int) DB::selectOne("select count as n from information_schema.innodb_metrics where name = 'lock_deadlocks'")->n;
});

it('cuatro administradores crean el mismo nombre a la vez: los cuatro quedan, numerados, sin deadlocks', function () {
    $antes = ($this->deadlocks)();
    $arranque = (string) (microtime(true) + 3);

    $procesos = array_map(fn (): Process => tap(new Process(
        [PHP_BINARY, base_path('tests/Concurrencia/creador.php'), (string) $this->drogueria->id, (string) $this->administrador->id, (string) $this->categoria->id, 'Pañales etapa 3', $arranque],
        base_path(), $this->entorno, null, 90,
    ))->start(), range(1, 4));

    $slugs = array_map(fn (Process $p): string => trim(tap($p)->wait()->getOutput()), $procesos);
    sort($slugs);

    expect($slugs)->toBe(['panales-etapa-3', 'panales-etapa-3-2', 'panales-etapa-3-3', 'panales-etapa-3-4'])
        ->and(Producto::count())->toBe(4)
        ->and(($this->deadlocks)() - $antes)->toBe(0);
});
