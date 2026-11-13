<?php

use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\User;
use App\Support\Tenancy\Drogueria;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
 * Activar medicamentos a la vez (HU-04.1), con procesos PHP reales. La
 * revisión encontró que bloquear el producto (que todavía no existe) tomaba un
 * bloqueo de hueco y dos activaciones se cruzaban en un deadlock, también de
 * medicamentos distintos. Se mide en el propio MySQL que no haya deadlocks: un
 * reintento de la transacción podría taparlos.
 */

afterEach(fn () => $this->truncateTablesForAllConnections());

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create();
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();
    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);

    $this->entorno = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'DB_URL' => ''];
    $this->deadlocks = fn (): int => (int) DB::selectOne("select count as n from information_schema.innodb_metrics where name = 'lock_deadlocks'")->n;

    $this->activarALaVez = function (array $maestroIds): array {
        $arranque = (string) (microtime(true) + 3);
        $procesos = array_map(fn (int $maestroId): Process => tap(new Process(
            [PHP_BINARY, base_path('tests/Concurrencia/activador.php'), (string) $this->drogueria->id, (string) $this->administrador->id, (string) $maestroId, '9800', $arranque],
            base_path(), $this->entorno, null, 90,
        ))->start(), $maestroIds);

        return array_map(fn (Process $p): string => trim(tap($p)->wait()->getOutput()), $procesos);
    };
});

it('seis activaciones de medicamentos distintos a la vez, la primera vez (sin categoría todavía): todas entran, sin deadlocks', function () {
    $maestros = CatalogoMaestro::factory()->count(6)->create()->pluck('id')->all();
    $antes = ($this->deadlocks)();

    $resultados = ($this->activarALaVez)($maestros);

    expect($resultados)->toBe(array_fill(0, 6, 'activado'))
        ->and(Producto::count())->toBe(6)
        ->and(Categoria::query()->where('slug', 'medicamentos')->count())->toBe(1)
        ->and(($this->deadlocks)() - $antes)->toBe(0);
});

it('cuatro activaciones del mismo medicamento a la vez: una entra y las otras dicen que ya está activo', function () {
    $maestro = CatalogoMaestro::factory()->create()->id;
    $antes = ($this->deadlocks)();

    $resultados = ($this->activarALaVez)([$maestro, $maestro, $maestro, $maestro]);
    sort($resultados);

    expect($resultados)->toBe(['activado', 'ya_activo', 'ya_activo', 'ya_activo'])
        ->and(Producto::count())->toBe(1)
        ->and(($this->deadlocks)() - $antes)->toBe(0);
});
