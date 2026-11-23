<?php

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Models\ActaBaja;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Support\Tenancy\Drogueria;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
 * Vencimientos con procesos PHP reales (HU-04.7). Un retenedor toma el lote
 * con FOR UPDATE y lo suelta después de que arrancan los demás: hacen fila
 * detrás del bloqueo y se cruzan de verdad.
 */

afterEach(fn () => $this->truncateTablesForAllConnections());

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create();
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();
    $this->regente = User::factory()->deDrogueria($this->drogueria)->create();
    PersonalSanitario::factory()->for($this->regente, 'usuario')->create(['vigencia_hasta' => '2030-12-31']);
    $this->regente->assignRole(RolBase::DirectorTecnico->value);
    $entorno = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'DB_URL' => ''];

    $this->producto = Producto::factory()->medicamento()->create();

    $inicio = microtime(true) + 3;
    $this->arranque = sprintf('%.6f', $inicio + 0.4);
    $this->cruzar = function (Lote $retenido, array ...$scripts) use ($inicio, $entorno): array {
        $proceso = fn (string $script, array $argumentos) => new Process([PHP_BINARY, base_path("tests/Concurrencia/{$script}"), ...array_map('strval', $argumentos)], base_path(), $entorno, null, 90);
        $retenedor = $proceso('retenedor.php', [$retenido->id, sprintf('%.6f', $inicio), '1.5']);
        $procesos = array_map(fn (array $s): Process => $proceso($s[0], array_slice($s, 1)), $scripts);
        foreach ([$retenedor, ...$procesos] as $p) {
            $p->start();
        }
        $salidas = array_map(fn (Process $p): string => trim(tap($p)->wait()->getOutput()), $procesos);
        expect(trim(tap($retenedor)->wait()->getOutput()))->toBe('retenido');

        return $salidas;
    };
});

it('la caja que llega tarde a las últimas unidades no dice que hay vencidas: se acaban de vender', function () {
    // Las cajas venden el 26/10/2026; el lote todavía se vende.
    $lote = Lote::factory()->deProducto($this->producto->id, $this->drogueria->id)->conUnidades(5)->venceEl('2027-06-30')->create();
    $caja = fn (int $numero, int $unidades): array => ['caja.php', $this->drogueria->id, $this->regente->id, $numero, $this->arranque, "{$this->producto->id}:{$unidades}"];

    $salidas = ($this->cruzar)($lote, $caja(1, 5), $caja(2, 1));
    sort($salidas);

    expect($salidas)->toBe(['sin_stock|a_tiempo', 'vendio|a_tiempo']);
});

it('la misma baja enviada dos veces a la vez registra una sola acta y las dos respuestas la devuelven', function () {
    // Recibido antes de la entrega: la baja exige entregarlo después de su ingreso (la fábrica pone el día real).
    $lote = Lote::factory()->deProducto($this->producto->id, $this->drogueria->id)->conUnidades(8)->venceEl('2026-12-01')->create(['fecha_ingreso' => '2026-09-01']);
    $baja = fn (): array => ['bajador.php', $this->drogueria->id, $this->regente->id, $lote->id, $lote->fresh()->version, 'MISMA-CLAVE', '2026-11-18', $this->arranque];

    $salidas = ($this->cruzar)($lote, $baja(), $baja());
    $acta = ActaBaja::query()->sole();

    expect($salidas)->toBe(["acta:{$acta->id}", "acta:{$acta->id}"])
        ->and(MovimientoInventario::count())->toBe(1)
        ->and($lote->fresh()->cantidad_actual)->toBe(0);
});
