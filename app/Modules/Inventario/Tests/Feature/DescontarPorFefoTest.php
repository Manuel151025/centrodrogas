<?php

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\DescontarPorFefo;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Exceptions\StockInsuficiente;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Shared\Enums\TipoMovimiento;
use App\Support\Tenancy\Drogueria;

/*
 * Descuento por FEFO de un documento de venta (R12, RF04-04): por producto,
 * primero el lote que vence primero; nunca uno vencido ni bloqueado; todo o
 * nada para el documento entero; idempotente por documento. La concurrencia
 * entre cajas se prueba con procesos reales en tests/Concurrencia.
 */

beforeEach(function () {
    $this->drogueria = enDrogueria();
    $this->producto = Producto::factory()->create();
    $this->vende = User::factory()->deDrogueria($this->drogueria)->create();
    $this->hoy = new DateTimeImmutable('2026-10-26');
    $this->ticket = 0;

    $this->lote = fn (int $unidades, string $vence, ?int $productoId = null): Lote => Lote::factory()
        ->deProducto($productoId ?? $this->producto->id, $this->drogueria->id)->conUnidades($unidades)->venceEl($vence)->create();

    // Cada venta es un ticket distinto, salvo que la prueba diga cuál.
    $this->venderTicket = fn (array $lineas, ?string $ticket = null): array => app(DescontarPorFefo::class)
        ->handle($lineas, $this->hoy, $this->vende->id, 'venta_mostrador', $ticket ?? 'POS-'.++$this->ticket);

    $this->vender = fn (int $cantidad): array => ($this->venderTicket)([$this->producto->id => $cantidad])[$this->producto->id];
});

it('vende primero del lote que vence primero, aunque haya entrado después', function () {
    $tardio = ($this->lote)(10, '2027-12-31');
    $temprano = ($this->lote)(10, '2027-01-31');

    expect(($this->vender)(3))->toBe([$temprano->id => 3])
        ->and($temprano->fresh()->cantidad_actual)->toBe(7)
        ->and($tardio->fresh()->cantidad_actual)->toBe(10);
});

it('abarca varios lotes cuando uno no alcanza, y agota el primero', function () {
    $primero = ($this->lote)(2, '2027-01-31');
    $segundo = ($this->lote)(10, '2027-03-31');

    expect(($this->vender)(5))->toBe([$primero->id => 2, $segundo->id => 3])
        ->and($primero->fresh()->estado)->toBe(EstadoLote::Agotado)
        ->and($segundo->fresh()->cantidad_actual)->toBe(7);
});

it('cada lote tocado deja su salida con saldo anterior y nuevo, y con la venta que la causó', function () {
    $primero = ($this->lote)(2, '2027-01-31');
    $segundo = ($this->lote)(10, '2027-03-31');

    ($this->venderTicket)([$this->producto->id => 5], 'POS-0001');

    $movimientos = MovimientoInventario::orderBy('id')->get();

    expect($movimientos->map(fn ($m) => [$m->lote_id, $m->tipo, $m->saldo_anterior, $m->cantidad, $m->saldo_nuevo])->all())
        ->toBe([
            [$primero->id, TipoMovimiento::SalidaVenta, 2, 2, 0],
            [$segundo->id, TipoMovimiento::SalidaVenta, 10, 3, 7],
        ])
        ->and($movimientos->pluck('documento_id')->unique()->all())->toBe(['POS-0001'])
        ->and($movimientos->pluck('user_id')->unique()->all())->toBe([$this->vende->id]);
});

it('nunca vende un lote cuya fecha ya pasó ni el que vence hoy, aunque su estado siga en disponible', function () {
    $vencido = ($this->lote)(10, '2026-10-01');
    $venceHoy = ($this->lote)(10, '2026-10-26');
    $bueno = ($this->lote)(10, '2026-10-27');

    expect(($this->vender)(4))->toBe([$bueno->id => 4])
        ->and($vencido->fresh()->cantidad_actual)->toBe(10)
        ->and($venceHoy->fresh()->cantidad_actual)->toBe(10);
});

it('el "hoy" se lee en hora de Colombia, venga en la zona que venga', function () {
    $venceManana = ($this->lote)(10, '2026-10-26');

    // 2026-10-26 03:00 UTC son las 22:00 del 25 en Bogotá: el lote que vence
    // el 26 todavía se vende. Leído en UTC, ya sería "hoy" y se negaría.
    $nocheDel25 = new DateTimeImmutable('2026-10-26 03:00', new DateTimeZone('UTC'));

    expect(app(DescontarPorFefo::class)->handle([$this->producto->id => 1], $nocheDel25, $this->vende->id, 'venta_mostrador', 'POS-UTC'))
        ->toBe([$this->producto->id => [$venceManana->id => 1]]);
});

it('de un medicamento no vende el lote al que le quedan menos de 30 días, aunque venza primero', function () {
    $medicamento = Producto::factory()->medicamento()->create();
    $corto = ($this->lote)(10, '2026-11-24', $medicamento->id);
    $justo = ($this->lote)(10, '2026-11-25', $medicamento->id);

    expect(($this->venderTicket)([$medicamento->id => 3]))->toBe([$medicamento->id => [$justo->id => 3]])
        ->and($corto->fresh()->cantidad_actual)->toBe(10);
});

it('si solo quedan lotes cortos de fecha, el medicamento no se vende y lo no farmacéutico sí', function () {
    $medicamento = Producto::factory()->medicamento()->create();
    ($this->lote)(10, '2026-11-24', $medicamento->id);
    $gaseosa = ($this->lote)(10, '2026-11-24');

    expect(fn () => ($this->venderTicket)([$medicamento->id => 1]))->toThrow(StockInsuficiente::class)
        ->and(($this->vender)(1))->toBe([$gaseosa->id => 1]);
});

it('un producto que Catalogo no reconoce se trata como medicamento: en la duda, 30 días', function () {
    $borrado = Producto::factory()->create();
    $lote = ($this->lote)(10, '2026-11-24', $borrado->id);
    $borrado->delete();

    expect(fn () => ($this->venderTicket)([$borrado->id => 1]))->toThrow(StockInsuficiente::class);

    expect($lote->fresh()->cantidad_actual)->toBe(10);
});

it('nunca vende un lote bloqueado', function () {
    $bloqueado = Lote::factory()->deProducto($this->producto->id, $this->drogueria->id)->venceEl('2027-01-31')->bloqueado()->create();
    $bueno = ($this->lote)(10, '2027-06-30');

    expect(($this->vender)(1))->toBe([$bueno->id => 1])
        ->and($bloqueado->fresh()->cantidad_actual)->toBe(10);
});

it('si no alcanzan las unidades vendibles no descuenta nada: todo o nada', function () {
    $uno = ($this->lote)(2, '2027-01-31');
    $otro = ($this->lote)(2, '2027-03-31');
    ($this->lote)(50, '2026-10-01');

    expect(fn () => ($this->vender)(5))->toThrow(StockInsuficiente::class);

    expect($uno->fresh()->cantidad_actual)->toBe(2)
        ->and($otro->fresh()->cantidad_actual)->toBe(2)
        ->and(MovimientoInventario::count())->toBe(0);
});

it('un ticket de varias líneas es todo o nada: si una no alcanza, ninguna se descuenta', function () {
    $panales = Producto::factory()->create();
    $loteAcetaminofen = ($this->lote)(10, '2027-01-31');
    $lotePanales = ($this->lote)(1, '2027-01-31', $panales->id);

    expect(fn () => ($this->venderTicket)([$this->producto->id => 2, $panales->id => 3]))->toThrow(StockInsuficiente::class);

    expect($loteAcetaminofen->fresh()->cantidad_actual)->toBe(10)
        ->and($lotePanales->fresh()->cantidad_actual)->toBe(1)
        ->and(MovimientoInventario::count())->toBe(0);

    expect(($this->venderTicket)([$panales->id => 1, $this->producto->id => 2]))
        ->toBe([$this->producto->id => [$loteAcetaminofen->id => 2], $panales->id => [$lotePanales->id => 1]]);
});

it('el mismo documento no se descuenta dos veces: repetirlo devuelve lo que ya se descontó', function () {
    $lote = ($this->lote)(10, '2027-01-31');

    $primera = ($this->venderTicket)([$this->producto->id => 3], 'PEDIDO-77');
    $repetida = ($this->venderTicket)([$this->producto->id => 3], 'PEDIDO-77');

    expect($repetida)->toBe($primera)
        ->and($lote->fresh()->cantidad_actual)->toBe(7)
        ->and(MovimientoInventario::count())->toBe(1);
});

it('vender exactamente lo que queda deja el lote en cero, agotado, y no más', function () {
    $lote = ($this->lote)(3, '2027-01-31');

    ($this->vender)(3);

    expect($lote->fresh()->cantidad_actual)->toBe(0)
        ->and($lote->fresh()->estado)->toBe(EstadoLote::Agotado)
        ->and(fn () => ($this->vender)(1))->toThrow(StockInsuficiente::class);
});

it('cada descuento sube la versión del lote, para el bloqueo optimista del panel', function () {
    $lote = ($this->lote)(10, '2027-01-31');

    ($this->vender)(1);
    ($this->vender)(1);

    expect($lote->fresh()->version)->toBe(2);
});

it('no toca lotes de otra droguería, aunque sean del mismo producto por id', function () {
    $otra = Drogueria::factory()->create();
    $productoAjeno = Producto::factory()->deDrogueria($otra)->create();
    Lote::factory()->deProducto($productoAjeno->id, $otra->id)->venceEl('2027-01-31')->create();

    expect(fn () => ($this->venderTicket)([$productoAjeno->id => 1]))->toThrow(StockInsuficiente::class);
});

it('rechaza un documento sin líneas, sin número o con una cantidad que no es positiva', function (array $lineas, string $documento) {
    ($this->lote)(10, '2027-01-31');

    expect(fn () => app(DescontarPorFefo::class)->handle($lineas, $this->hoy, $this->vende->id, 'venta_mostrador', $documento))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'sin líneas' => [[], 'POS-1'],
    'cantidad cero' => [fn () => [$this->producto->id => 0], 'POS-1'],
    'cantidad negativa' => [fn () => [$this->producto->id => -1], 'POS-1'],
    'sin número de documento' => [fn () => [$this->producto->id => 1], '  '],
]);
