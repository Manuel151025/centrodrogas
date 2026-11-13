<?php

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\DescontarPorFefo;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Support\Tenancy\Drogueria;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
 * Concurrencia real (CLAUDE.md, Pruebas): cajas en procesos PHP separados,
 * cada una con su conexión, compitiendo por las mismas unidades.
 *
 * No usa RefreshDatabase: los datos tienen que quedar confirmados para que los
 * otros procesos los vean. Usa DatabaseTruncation (tests/Pest.php) y limpia
 * también al terminar, para no dejar nada a las suites que corran después.
 *
 * Además del resultado de cada caja, mide en el propio MySQL que no hubo
 * deadlocks (un reintento podría taparlos) y que sí hubo esperas por bloqueo
 * (sin ellas, las cajas no compitieron y la prueba no mediría nada).
 */

afterEach(fn () => $this->truncateTablesForAllConnections());

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create();
    enDrogueria($this->drogueria);
    $this->cajero = User::factory()->deDrogueria($this->drogueria)->create();
    $this->entorno = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'DB_URL' => ''];

    $this->lanzar = function (string $script, array $argumentos): Process {
        $proceso = new Process([PHP_BINARY, base_path("tests/Concurrencia/{$script}"), ...$argumentos], base_path(), $this->entorno, null, 90);
        $proceso->start();

        return $proceso;
    };

    $this->contadores = fn (): array => [
        'deadlocks' => (int) DB::selectOne("select count as n from information_schema.innodb_metrics where name = 'lock_deadlocks'")->n,
        'esperas' => (int) DB::selectOne("show global status like 'Innodb_row_lock_waits'")->Value,
    ];
});

it('ocho cajas, tickets de dos productos en orden inverso, por las últimas tres unidades de cada uno: tres tickets completos, sin deadlocks', function () {
    $acetaminofen = Producto::factory()->create();
    $panales = Producto::factory()->create();

    // Tres lotes de una unidad por producto: el FEFO recorre varios lotes y
    // el plan de MySQL deja de ser el trivial de un solo lote.
    foreach ([$acetaminofen, $panales] as $producto) {
        foreach (['2027-01-31', '2027-02-28', '2027-03-31'] as $vence) {
            Lote::factory()->deProducto($producto->id, $this->drogueria->id)->conUnidades(1)->venceEl($vence)->create();
        }
    }

    // Con estadísticas al día, como las tendrá producción, MySQL prefiere el
    // índice FEFO; sobre una tabla recién creada elegiría PRIMARY por su cuenta
    // y la prueba no vería lo que hace FORCE INDEX.
    DB::statement('ANALYZE TABLE lotes');

    $antes = ($this->contadores)();
    $arranque = sprintf('%.6f', microtime(true) + 8);

    $cajas = collect(range(1, 8))->map(fn (int $caja): Process => ($this->lanzar)('caja.php', [
        $this->drogueria->id, $this->cajero->id, $caja, $arranque,
        $caja % 2 === 0 ? "{$acetaminofen->id}:1,{$panales->id}:1" : "{$panales->id}:1,{$acetaminofen->id}:1",
    ]));

    $resultados = $cajas->map(fn (Process $p): array => explode('|', trim(tap($p)->wait()->getOutput()).'|'));
    $despues = ($this->contadores)();
    $ventas = $resultados->pluck(0);

    expect($ventas->reject(fn (string $r): bool => in_array($r, ['vendio', 'sin_stock'], true))->all())->toBe([])
        ->and($ventas->filter(fn (string $r): bool => $r === 'vendio')->count())->toBe(3)
        ->and($ventas->filter(fn (string $r): bool => $r === 'sin_stock')->count())->toBe(5)
        ->and($resultados->filter(fn (array $r): bool => $r[1] === 'a_tiempo')->count())->toBeGreaterThanOrEqual(6)
        ->and($despues['deadlocks'] - $antes['deadlocks'])->toBe(0)
        ->and($despues['esperas'] - $antes['esperas'])->toBeGreaterThan(0);

    foreach ([$acetaminofen, $panales] as $producto) {
        $lotes = Lote::where('producto_id', $producto->id)->get();
        $salidas = MovimientoInventario::where('producto_id', $producto->id)->get();

        expect($lotes->sum('cantidad_actual'))->toBe(0)
            ->and($lotes->every(fn (Lote $l): bool => $l->estado === EstadoLote::Agotado))->toBeTrue()
            ->and($salidas)->toHaveCount(3)
            ->and($salidas->every(fn ($m): bool => [$m->saldo_anterior, $m->saldo_nuevo] === [1, 0]))->toBeTrue()
            ->and($salidas->pluck('lote_id')->unique())->toHaveCount(3);
    }

    // Cada ticket que vendió se llevó un acetaminofén y unos pañales: nada a medias.
    expect(MovimientoInventario::get()->groupBy('documento_id')->map->count()->unique()->values()->all())->toBe([2]);
})->group('concurrencia');

it('vender solo bloquea los lotes vendibles de lo que se vende: ni los de otro producto ni los cortos de fecha', function () {
    $vendido = Producto::factory()->create();
    $otro = Producto::factory()->create();
    $medicamento = Producto::factory()->medicamento()->create();
    foreach ([$vendido, $otro, $medicamento] as $producto) {
        foreach (range(1, 6) as $mes) {
            Lote::factory()->deProducto($producto->id, $this->drogueria->id)->conUnidades(5)->venceEl("2027-0{$mes}-15")->create();
        }
    }
    // Al medicamento le quedan menos de 30 días en este lote: no es vendible y no debe bloquearse.
    $corto = Lote::factory()->deProducto($medicamento->id, $this->drogueria->id)->conUnidades(5)->venceEl('2026-11-10')->create();
    DB::statement('ANALYZE TABLE lotes');

    $idsQueNoSeTocan = [...Lote::where('producto_id', $otro->id)->pluck('id')->all(), $corto->id];

    // La venta queda dentro de una transacción abierta para mirar sus bloqueos antes del commit.
    DB::beginTransaction();
    try {
        app(DescontarPorFefo::class)
            ->handle([$vendido->id => 1, $medicamento->id => 1], new DateTimeImmutable('2026-10-26'), $this->cajero->id, 'venta_mostrador', 'POS-LOCKS');

        $bloqueos = collect(DB::select(
            "select index_name, lock_mode, lock_data from performance_schema.data_locks
             where object_schema = database() and object_name = 'lotes' and lock_type = 'RECORD'",
        ));
    } finally {
        DB::rollBack();
    }

    // Solo record locks: ni gap locks ni next-key locks, que son los que bloquean
    // de más y los que causaban el deadlock. (El S,REC_NOT_GAP del índice único
    // lo pone la clave foránea del movimiento, sobre el mismo lote vendido.)
    // `lock_data` termina en el id del lote, sea PRIMARY ("7") o un índice ("1, 1, 7").
    $filas = $bloqueos->map(fn (object $b): int => (int) last(explode(', ', $b->lock_data)));

    expect($bloqueos->reject(fn (object $b): bool => str_ends_with($b->lock_mode, 'REC_NOT_GAP'))->all())->toBe([])
        ->and($filas->intersect($idsQueNoSeTocan)->values()->all())->toBe([])
        ->and($bloqueos->where('index_name', 'PRIMARY')->where('lock_mode', 'X,REC_NOT_GAP'))->not->toBeEmpty();
})->group('concurrencia');

it('un lote que se bloquea mientras una caja espera no se vende: la caja lo vuelve a mirar con el bloqueo puesto', function () {
    $producto = Producto::factory()->create();
    $lote = Lote::factory()->deProducto($producto->id, $this->drogueria->id)->conUnidades(5)->venceEl('2027-01-31')->create();

    $arranque = microtime(true) + 6;
    $bloqueador = ($this->lanzar)('bloqueador.php', [$lote->id, sprintf('%.6f', $arranque), '3']);
    // La caja arranca un segundo después: el lote ya está tomado y todavía figura disponible.
    $caja = ($this->lanzar)('caja.php', [$this->drogueria->id, $this->cajero->id, 1, sprintf('%.6f', $arranque + 1), "{$producto->id}:1"]);

    $caja->wait();
    $bloqueador->wait();

    expect(trim($bloqueador->getOutput()))->toBe('bloqueado')
        ->and(explode('|', trim($caja->getOutput())))->toBe(['sin_stock', 'a_tiempo'])
        ->and($lote->fresh()->cantidad_actual)->toBe(5)
        ->and($lote->fresh()->estado)->toBe(EstadoLote::Bloqueado)
        ->and(MovimientoInventario::count())->toBe(0);
})->group('concurrencia');
