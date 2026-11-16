<?php

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\RegistrarEntrada;
use App\Modules\Inventario\Data\EntradaDeLote;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Exceptions\EntradaRechazada;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\Proveedor;
use App\Modules\Shared\Enums\TipoMovimiento;
use App\Support\Tenancy\Drogueria;
use Illuminate\Database\QueryException;

/*
 * Recepción técnica de un lote (Res. 1403 de 2007, RF04-03): se registra
 * completo, con su movimiento, o no se registra nada.
 */

beforeEach(function () {
    $this->drogueria = enDrogueria();
    $this->producto = Producto::factory()->medicamento()->create();
    $this->proveedor = Proveedor::factory()->autorizado()->create();
    $this->recibe = User::factory()->deDrogueria($this->drogueria)->create();

    $this->entrada = fn (array $cambios = []): EntradaDeLote => new EntradaDeLote(...array_merge([
        'productoId' => $this->producto->id,
        'proveedorId' => $this->proveedor->id,
        'numeroLote' => ' l2026a ',
        'fechaVencimiento' => new DateTimeImmutable('2027-06-30'),
        'cantidad' => 24,
        'costoUnitario' => '1850.50',
        'numeroFactura' => 'FV-1001',
        'recibidoPor' => $this->recibe->id,
        'hoy' => new DateTimeImmutable('2026-10-26'),
    ], $cambios));

    $this->registrar = fn (array $cambios = []): Lote => app(RegistrarEntrada::class)->handle(($this->entrada)($cambios));
});

it('registra el lote disponible y su entrada, con proveedor, factura y quién lo recibió', function () {
    $lote = ($this->registrar)()->fresh();
    $movimiento = MovimientoInventario::sole();

    expect($lote->numero_lote)->toBe('L2026A')
        ->and($lote->estado)->toBe(EstadoLote::Disponible)
        ->and($lote->cantidad_inicial)->toBe(24)
        ->and($lote->cantidad_actual)->toBe(24)
        ->and($lote->costo_unitario)->toBe('1850.50')
        ->and($lote->fecha_ingreso->format('Y-m-d'))->toBe('2026-10-26')
        ->and($lote->drogueria_id)->toBe($this->drogueria->id)
        ->and($movimiento->tipo)->toBe(TipoMovimiento::EntradaCompra)
        ->and([$movimiento->saldo_anterior, $movimiento->cantidad, $movimiento->saldo_nuevo])->toBe([0, 24, 24])
        ->and([$movimiento->documento_tipo, $movimiento->documento_id])->toBe(['factura_proveedor', 'FV-1001'])
        ->and($movimiento->user_id)->toBe($this->recibe->id)
        ->and($movimiento->lote_id)->toBe($lote->id);
});

it('no recibe un medicamento al que le queden menos de 30 días; con 30 justos, sí', function () {
    // Hoy es 2026-10-26: 29 días después es el 24 de noviembre; 30, el 25.
    expect(fn () => ($this->registrar)(['fechaVencimiento' => new DateTimeImmutable('2026-10-25')]))->toThrow(EntradaRechazada::class)
        ->and(fn () => ($this->registrar)(['fechaVencimiento' => new DateTimeImmutable('2026-10-27')]))->toThrow(EntradaRechazada::class)
        ->and(fn () => ($this->registrar)(['fechaVencimiento' => new DateTimeImmutable('2026-11-24')]))->toThrow(EntradaRechazada::class);

    expect(Lote::count())->toBe(0);

    ($this->registrar)(['fechaVencimiento' => new DateTimeImmutable('2026-11-25')]);
    expect(Lote::count())->toBe(1);
});

it('lo no farmacéutico se recibe hasta la víspera de su vencimiento, no el día que vence', function () {
    $gaseosa = Producto::factory()->create();

    expect(fn () => ($this->registrar)(['productoId' => $gaseosa->id, 'fechaVencimiento' => new DateTimeImmutable('2026-10-26')]))
        ->toThrow(EntradaRechazada::class);

    ($this->registrar)(['productoId' => $gaseosa->id, 'fechaVencimiento' => new DateTimeImmutable('2026-10-27')]);
    expect(Lote::count())->toBe(1);
});

it('rechaza la entrada sin dejar rastro cuando :dataset', function (array $cambios) {
    expect(fn () => ($this->registrar)($cambios))->toThrow(EntradaRechazada::class);

    expect(Lote::withoutGlobalScopes()->count())->toBe(0)
        ->and(MovimientoInventario::withoutGlobalScopes()->count())->toBe(0);
})->with([
    'la cantidad es cero' => [['cantidad' => 0]],
    'la cantidad es negativa' => [['cantidad' => -5]],
    'falta el número de lote' => [['numeroLote' => '   ']],
    'falta la factura' => [['numeroFactura' => '']],
    'el costo es negativo' => [['costoUnitario' => '-100']],
    'el costo no es un valor en pesos' => [['costoUnitario' => '1.850,50']],
]);

it('no recibe para un producto ni de un proveedor de otra droguería', function () {
    $otra = Drogueria::factory()->create();
    $productoAjeno = Producto::factory()->deDrogueria($otra)->create();
    $proveedorAjeno = Proveedor::factory()->autorizado()->deDrogueria($otra)->create();

    expect(fn () => ($this->registrar)(['productoId' => $productoAjeno->id]))->toThrow(EntradaRechazada::class)
        ->and(fn () => ($this->registrar)(['proveedorId' => $proveedorAjeno->id]))->toThrow(EntradaRechazada::class, 'no existe en esta droguería');

    expect(Lote::withoutGlobalScopes()->count())->toBe(0);
});

it('solo recibe de un proveedor autorizado ese día: ni inactivo, ni sin autorizar, ni vencido, ni revocado (Res. 1403)', function () {
    $casos = [
        'inactivo' => Proveedor::factory()->autorizado()->inactivo()->create(),
        'sin autorizar' => Proveedor::factory()->create(),
        'vencido el día anterior' => Proveedor::factory()->autorizado('2026-10-25')->create(),
    ];

    foreach ($casos as $nombre => $proveedor) {
        expect(fn () => ($this->registrar)(['proveedorId' => $proveedor->id]))->toThrow(EntradaRechazada::class, 'no está autorizado');
    }

    // El último día de la autorización todavía recibe.
    expect(($this->registrar)(['proveedorId' => Proveedor::factory()->autorizado('2026-10-26')->create()->id])->exists)->toBeTrue();

    expect(Lote::withoutGlobalScopes()->count())->toBe(1);
});

it('la entrada es atómica: si el movimiento no se puede guardar, tampoco queda el lote', function () {
    // Un usuario que no existe hace fallar el movimiento, que se guarda después del lote.
    expect(fn () => ($this->registrar)(['recibidoPor' => 999_999]))->toThrow(QueryException::class);

    expect(Lote::withoutGlobalScopes()->count())->toBe(0);
});

it('el mismo número de lote en dos facturas son dos entradas, cada una con su costo', function () {
    ($this->registrar)(['numeroFactura' => 'FV-1001', 'costoUnitario' => '1850.00']);
    ($this->registrar)(['numeroFactura' => 'FV-1077', 'costoUnitario' => '1900.00', 'cantidad' => 12]);

    expect(Lote::where('numero_lote', 'L2026A')->orderBy('id')->pluck('costo_unitario')->all())->toBe(['1850.00', '1900.00']);
});
