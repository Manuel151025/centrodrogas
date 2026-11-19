<?php

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\BloquearLote;
use App\Modules\Inventario\Actions\DescontarPorFefo;
use App\Modules\Inventario\Contracts\ConsultaInventario;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Exceptions\BloqueoSinMotivo;
use App\Modules\Inventario\Exceptions\LoteNoEncontrado;
use App\Modules\Inventario\Exceptions\StockInsuficiente;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\SinDrogueriaActual;
use App\Support\Trazabilidad\CorrelationId;
use Illuminate\Support\Facades\DB;

/*
 * Retiro de un lote de la venta (alerta sanitaria) y el contrato de
 * disponibilidad que usarán la tienda, el carrito y el mostrador (ADR-11).
 */

beforeEach(function () {
    $this->drogueria = enDrogueria();
    $this->producto = Producto::factory()->create();
    $this->regente = User::factory()->deDrogueria($this->drogueria)->create();
    $this->hoy = new DateTimeImmutable('2026-10-26');

    $this->lote = fn (int $unidades, string $vence, string $numero, ?int $productoId = null): Lote => Lote::factory()
        ->deProducto($productoId ?? $this->producto->id, $this->drogueria->id)
        ->conUnidades($unidades)->venceEl($vence)->create(['numero_lote' => $numero]);

    $this->disponibles = fn (array $ids): array => app(ConsultaInventario::class)->disponibles($ids, $this->hoy);
});

it('bloquear un lote retira de la venta todas sus entradas, con quién, cuándo y por qué', function () {
    $entrada1 = ($this->lote)(5, '2027-01-31', 'A123');
    $entrada2 = ($this->lote)(7, '2027-01-31', 'A123');
    $otro = ($this->lote)(3, '2027-02-28', 'B456');

    $bloqueadas = app(BloquearLote::class)->handle($this->producto->id, ' a123 ', 'Alerta sanitaria INVIMA', $this->regente->id, new DateTimeImmutable('2026-10-26 09:30'));

    expect($bloqueadas)->toBe(2)
        ->and($entrada1->fresh()->estado)->toBe(EstadoLote::Bloqueado)
        ->and($entrada2->fresh()->estado)->toBe(EstadoLote::Bloqueado)
        ->and($entrada1->fresh()->motivo_bloqueo)->toBe('Alerta sanitaria INVIMA')
        ->and($entrada1->fresh()->bloqueado_por)->toBe($this->regente->id)
        ->and($entrada1->fresh()->bloqueado_at->format('Y-m-d H:i'))->toBe('2026-10-26 09:30')
        ->and($otro->fresh()->estado)->toBe(EstadoLote::Disponible)
        ->and(($this->disponibles)([$this->producto->id]))->toBe([$this->producto->id => 3]);

    expect(fn () => app(DescontarPorFefo::class)->handle([$this->producto->id => 4], $this->hoy, $this->regente->id, 'venta_mostrador', 'POS-1'))
        ->toThrow(StockInsuficiente::class);
});

it('bloquear exige un motivo y un lote que exista en esta droguería', function () {
    ($this->lote)(5, '2027-01-31', 'A123');

    expect(fn () => app(BloquearLote::class)->handle($this->producto->id, 'A123', '  ', $this->regente->id, new DateTimeImmutable))
        ->toThrow(BloqueoSinMotivo::class)
        ->and(fn () => app(BloquearLote::class)->handle($this->producto->id, 'NO-EXISTE', 'Alerta', $this->regente->id, new DateTimeImmutable))
        ->toThrow(LoteNoEncontrado::class);

    expect(Lote::sole()->estado)->toBe(EstadoLote::Disponible);
});

it('el motivo de una alerta sanitaria cabe aunque sea largo', function () {
    $lote = ($this->lote)(5, '2027-01-31', 'A123');
    $alerta = str_repeat('Alerta sanitaria INVIMA: retiro del mercado por falla de calidad. ', 10);

    app(BloquearLote::class)->handle($this->producto->id, 'A123', $alerta, $this->regente->id, new DateTimeImmutable);

    expect($lote->fresh()->motivo_bloqueo)->toBe(trim($alerta));
});

it('un lote ya bloqueado conserva su primer motivo', function () {
    $lote = ($this->lote)(5, '2027-01-31', 'A123');
    app(BloquearLote::class)->handle($this->producto->id, 'A123', 'Avería en bodega', $this->regente->id, new DateTimeImmutable);

    $bloqueadas = app(BloquearLote::class)->handle($this->producto->id, 'A123', 'Otra cosa', $this->regente->id, new DateTimeImmutable);

    expect($bloqueadas)->toBe(0)
        ->and($lote->fresh()->motivo_bloqueo)->toBe('Avería en bodega');
});

it('cada alerta queda en la bitácora, también la segunda sobre un lote ya bloqueado', function () {
    $lote = ($this->lote)(5, '2027-01-31', 'A123');

    app(BloquearLote::class)->handle($this->producto->id, 'A123', ' Avería en bodega ', $this->regente->id, new DateTimeImmutable);
    app(BloquearLote::class)->handle($this->producto->id, 'A123', 'Alerta sanitaria INVIMA', $this->regente->id, new DateTimeImmutable);

    $registros = RegistroAuditoria::query()->orderBy('id')->get();

    expect($registros)->toHaveCount(2)
        ->and($registros->pluck('accion')->all())->toBe(['lote.bloqueado', 'lote.alerta_adicional'])
        ->and($registros->pluck('modelo_id')->all())->toBe([(string) $lote->id, (string) $lote->id])
        ->and($registros->pluck('user_id')->all())->toBe([$this->regente->id, $this->regente->id])
        ->and($registros[0]->antes_json)->toBe(['estado' => 'disponible'])
        ->and($registros[0]->despues_json)->toEqual(['estado' => 'bloqueado', 'motivo' => 'Avería en bodega'])
        ->and($registros[1]->despues_json)->toBe(['motivo' => 'Alerta sanitaria INVIMA']);
});

it('un bloqueo que no encuentra el lote no deja auditoría', function () {
    ($this->lote)(5, '2027-01-31', 'A123');

    expect(fn () => app(BloquearLote::class)->handle($this->producto->id, 'NO-EXISTE', 'Alerta', $this->regente->id, new DateTimeImmutable))
        ->toThrow(LoteNoEncontrado::class);

    expect(RegistroAuditoria::count())->toBe(0);
});

it('cada movimiento de inventario lleva el correlation_id de lo que lo causó', function () {
    ($this->lote)(5, '2027-01-31', 'A123');

    app(DescontarPorFefo::class)->handle([$this->producto->id => 2], $this->hoy, $this->regente->id, 'venta_mostrador', 'POS-9');

    expect(MovimientoInventario::sole()->correlation_id)->toBe(CorrelationId::actual());
});

it('la disponibilidad suma solo lotes vendibles y responde por varios productos con dos consultas', function () {
    $otroProducto = Producto::factory()->create();
    $sinLotes = Producto::factory()->create();
    ($this->lote)(5, '2027-01-31', 'A1');
    ($this->lote)(7, '2027-03-31', 'A2');
    ($this->lote)(9, '2026-10-26', 'VENCE-HOY');
    ($this->lote)(4, '2027-01-31', 'B1', $otroProducto->id);
    Lote::factory()->deProducto($otroProducto->id, $this->drogueria->id)->bloqueado()->create();

    $consultas = 0;
    DB::listen(function () use (&$consultas) {
        $consultas++;
    });

    expect(($this->disponibles)([$this->producto->id, $otroProducto->id, $sinLotes->id]))
        ->toBe([$this->producto->id => 12, $otroProducto->id => 4, $sinLotes->id => 0])
        // Una a Catalogo (qué sigue vigente y de qué tipo, HU-04.9) y una a los lotes, sean cuantos sean los productos.
        ->and($consultas)->toBe(2);
});

it('la disponibilidad de un medicamento no cuenta los lotes a los que les quedan menos de 30 días', function () {
    $medicamento = Producto::factory()->medicamento()->create();
    ($this->lote)(5, '2026-11-24', 'CORTO', $medicamento->id);
    ($this->lote)(7, '2026-11-25', 'JUSTO', $medicamento->id);
    ($this->lote)(9, '2026-11-24', 'GASEOSA');

    expect(($this->disponibles)([$medicamento->id, $this->producto->id]))
        ->toBe([$medicamento->id => 7, $this->producto->id => 9]);
});

it('la disponibilidad no cuenta lotes de otra droguería y falla cerrado sin droguería actual', function () {
    $otra = Drogueria::factory()->create();
    $ajeno = Producto::factory()->deDrogueria($otra)->create();
    Lote::factory()->deProducto($ajeno->id, $otra->id)->venceEl('2027-01-31')->create();

    expect(($this->disponibles)([$ajeno->id]))->toBe([$ajeno->id => 0]);

    app()->forgetScopedInstances();
    expect(fn () => ($this->disponibles)([$ajeno->id]))->toThrow(SinDrogueriaActual::class);
});
