<?php

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Models\Existencia;
use App\Support\Tenancy\Drogueria;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
 * Fijar el primer stock mínimo a la vez (HU-04.8), con procesos PHP reales.
 * Un SELECT … FOR UPDATE sobre una fila que no existe toma un bloqueo de hueco
 * y dos inserciones chocan en un deadlock; por eso la acción crea la fila
 * antes de bloquearla (lo encontró la revisión).
 */

afterEach(fn () => $this->truncateTablesForAllConnections());

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create();
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();
    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);
    $entorno = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'DB_URL' => ''];

    $this->cruzar = function (array ...$pedidos) use ($entorno): array {
        $arranque = sprintf('%.6f', microtime(true) + 3);
        $procesos = array_map(fn (array $p): Process => new Process(
            [PHP_BINARY, base_path('tests/Concurrencia/fijador.php'), (string) $this->drogueria->id, (string) $this->administrador->id, ...array_map('strval', $p), $arranque],
            base_path(), $entorno, null, 90,
        ), $pedidos);
        foreach ($procesos as $p) {
            $p->start();
        }

        return array_map(fn (Process $p): string => trim(tap($p)->wait()->getOutput()), $procesos);
    };
    $this->deadlocks = fn (): int => (int) DB::selectOne("select count as n from information_schema.innodb_metrics where name = 'lock_deadlocks'")->n;
});

it('cuatro personas fijan a la vez el primer mínimo de cuatro productos distintos: todas lo guardan, sin deadlock', function () {
    $productos = Producto::factory()->count(4)->create();
    $antes = ($this->deadlocks)();

    $salidas = ($this->cruzar)(...$productos->map(fn (Producto $p): array => [$p->id, 10, 0])->all());

    expect($salidas)->toBe(['fijado', 'fijado', 'fijado', 'fijado'])
        ->and(Existencia::query()->whereNotNull('stock_minimo')->count())->toBe(4)
        ->and(($this->deadlocks)() - $antes)->toBe(0);
});

it('dos personas fijan a la vez el primer mínimo del mismo producto: una lo guarda y la otra ve el choque', function () {
    $producto = Producto::factory()->create();

    $salidas = ($this->cruzar)([$producto->id, 10, 0], [$producto->id, 20, 0]);
    sort($salidas);

    expect($salidas)->toBe(['choque', 'fijado'])
        ->and(Existencia::query()->sole()->version)->toBe(1);
});
