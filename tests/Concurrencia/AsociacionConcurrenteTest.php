<?php

use App\Modules\Catalogo\Data\Gtin;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\User;
use App\Support\Tenancy\Drogueria;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
 * Asociar el mismo código de barras a la vez (HU-03.4), con procesos PHP
 * reales: dos cajas reciben la misma referencia nueva en el mismo momento. El
 * que pierde la carrera choca con el índice único y tiene que terminar bien:
 * «asociado» si era al mismo producto, «ya es de otro» si no. Nunca dos filas,
 * nunca un error sin explicar.
 */

afterEach(fn () => $this->truncateTablesForAllConnections());

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create();
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();
    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create();
    $this->vendedor->assignRole(RolBase::Vendedor->value);
    $this->codigo = '770200102351'.Gtin::digitoDeControl('770200102351');

    $entorno = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'DB_URL' => ''];

    $this->asociarALaVez = function (array $productoIds) use ($entorno): array {
        $arranque = (string) (microtime(true) + 3);
        $procesos = array_map(fn (int $productoId): Process => tap(new Process(
            [PHP_BINARY, base_path('tests/Concurrencia/asociador.php'), (string) $this->drogueria->id, (string) $this->vendedor->id, $this->codigo, (string) $productoId, $arranque],
            base_path(), $entorno, null, 90,
        ))->start(), $productoIds);

        $resultados = array_map(fn (Process $p): string => trim(tap($p)->wait()->getOutput()), $procesos);
        sort($resultados);

        return $resultados;
    };
});

it('cuatro a la vez asocian el mismo código al mismo producto: todos terminan bien y queda una sola fila', function () {
    $panales = Producto::factory()->create(['nombre' => 'Pañales etapa 3'])->id;

    expect(($this->asociarALaVez)([$panales, $panales, $panales, $panales]))->toBe(['asociado', 'asociado', 'asociado', 'asociado'])
        ->and(CodigoBarras::count())->toBe(1);
});

it('dos a la vez asocian el mismo código a productos distintos: uno gana y el otro sabe que ya es de otro', function () {
    $panales = Producto::factory()->create(['nombre' => 'Pañales etapa 3'])->id;
    $crema = Producto::factory()->create(['nombre' => 'Crema antipañalitis'])->id;

    expect(($this->asociarALaVez)([$panales, $crema]))->toBe(['asociado', 'de_otro'])
        ->and(CodigoBarras::count())->toBe(1);
});
