<?php

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Support\Tenancy\Drogueria;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
 * Ajustar un lote mientras otros lo tocan (HU-04.6), con procesos PHP reales.
 * Un retenedor toma el lote con FOR UPDATE un momento antes y lo suelta
 * después de que arrancan los demás: todos hacen fila detrás del bloqueo y se
 * cruzan de verdad, no por suerte del reloj.
 */

afterEach(fn () => $this->truncateTablesForAllConnections());

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create();
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();
    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);
    $entorno = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'DB_URL' => ''];

    $this->producto = Producto::factory()->create();
    $this->lote = Lote::factory()->deProducto($this->producto->id, $this->drogueria->id)->conUnidades(10)->venceEl('2027-06-30')->create();

    $inicio = microtime(true) + 3;
    // Los demás arrancan mientras el retenedor tiene el lote.
    $this->arranque = sprintf('%.6f', $inicio + 0.4);

    /**
     * Corre el retenedor y los scripts dados (ruta relativa y argumentos) a la vez.
     *
     * @return list<string> la salida de cada script
     */
    $this->cruzar = function (array ...$scripts) use ($inicio, $entorno): array {
        $proceso = fn (string $script, array $argumentos) => new Process([PHP_BINARY, base_path("tests/Concurrencia/{$script}"), ...$argumentos], base_path(), $entorno, null, 90);
        $retenedor = $proceso('retenedor.php', [(string) $this->lote->id, sprintf('%.6f', $inicio), '1.5']);
        $procesos = array_map(fn (array $s): Process => $proceso($s[0], array_map('strval', array_slice($s, 1))), $scripts);
        foreach ([$retenedor, ...$procesos] as $p) {
            $p->start();
        }
        $salidas = array_map(fn (Process $p): string => trim(tap($p)->wait()->getOutput()), $procesos);
        expect(trim(tap($retenedor)->wait()->getOutput()))->toBe('retenido');

        return $salidas;
    };
    $this->ajuste = fn (int $diferencia, string $clave, ?int $visto = null): array => ['ajustador.php', $this->drogueria->id, $this->administrador->id, $this->lote->id, $diferencia, $clave, $this->arranque, ...($visto === null ? [] : [$visto])];
    $this->venta = fn (int $caja): array => ['caja.php', $this->drogueria->id, $this->administrador->id, $caja, $this->arranque, "{$this->producto->id}:1"];
});

it('un ajuste de −2 y dos ventas de 1 a la vez sobre un lote de 10: quedan 6 y los saldos encadenan', function () {
    $salidas = ($this->cruzar)(($this->ajuste)(-2, 'AJUSTE-1'), ($this->venta)(1), ($this->venta)(2));

    expect($salidas[0])->toBe('ajustado')
        ->and(str_starts_with($salidas[1], 'vendio'))->toBeTrue()
        ->and(str_starts_with($salidas[2], 'vendio'))->toBeTrue()
        ->and($this->lote->fresh()->cantidad_actual)->toBe(6);

    // Cada movimiento parte del saldo en que terminó el anterior: nadie leyó un saldo viejo.
    $movimientos = MovimientoInventario::query()->where('lote_id', $this->lote->id)->orderBy('id')->get();
    $saldo = 10;
    foreach ($movimientos as $m) {
        expect($m->saldo_anterior)->toBe($saldo);
        $saldo = $m->saldo_nuevo;
    }
    expect($saldo)->toBe(6)->and($movimientos)->toHaveCount(3);
});

it('dos personas cuentan el mismo lote a la vez y las dos encuentran 2 menos: una se aplica, a la otra se le pide volver a contar', function () {
    // Las dos abrieron el ajuste cuando el lote no tenía ninguno (visto = 0).
    $salidas = ($this->cruzar)(($this->ajuste)(-2, 'CONTEO-A', 0), ($this->ajuste)(-2, 'CONTEO-B', 0));
    sort($salidas);

    expect($salidas[0])->toBe('ajustado')
        ->and($salidas[1])->toContain('Otra persona ajustó este lote mientras usted contaba (de 10 a 8)')
        ->and($this->lote->fresh()->cantidad_actual)->toBe(8)
        ->and(MovimientoInventario::query()->where('lote_id', $this->lote->id)->count())->toBe(1);
});
