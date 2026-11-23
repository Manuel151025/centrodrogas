<?php

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\RegistrarEntrada;
use App\Modules\Inventario\Data\EntradaDeLote;
use App\Modules\Inventario\Exceptions\MovimientoInmutable;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\Proveedor;
use App\Support\Tenancy\Drogueria;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * El esquema de Inventario (doc 03 §6.5, ADR-12) y lo que la base hace cumplir
 * sola: movimientos inmutables, stock nunca negativo y nada cruzado entre
 * droguerías.
 */

beforeEach(function () {
    $this->drogueria = enDrogueria();
    $this->producto = Producto::factory()->create();
    $this->proveedor = Proveedor::factory()->autorizado()->create();
    $this->recibe = User::factory()->deDrogueria($this->drogueria)->create();

    $this->lote = app(RegistrarEntrada::class)->handle(new EntradaDeLote(
        productoId: $this->producto->id, proveedorId: $this->proveedor->id, numeroLote: 'L2026A',
        fechaVencimiento: new DateTimeImmutable('2027-06-30'), cantidad: 10, costoUnitario: '1500.00',
        documento: 'FV-1001', recibidoPor: $this->recibe->id, hoy: new DateTimeImmutable('2026-10-26'),
    ));
});

it('crea la tabla con las columnas del doc 03 §6.5, más drogueria_id y el bloqueo en lotes', function (string $tabla, array $columnas) {
    expect(Schema::getColumnListing($tabla))->toEqualCanonicalizing($columnas);
})->with([
    'proveedores' => ['proveedores', [
        'id', 'drogueria_id', 'nombre', 'nit', 'contacto', 'telefono', 'email', 'formato_lista', 'dias_entrega',
        'activo', 'version', 'autorizado_at', 'autorizado_por', 'autorizacion_soporte', 'autorizacion_vence', 'created_at', 'updated_at',
    ]],
    'lotes' => ['lotes', [
        'id', 'drogueria_id', 'producto_id', 'proveedor_id', 'origen', 'numero_lote', 'fecha_vencimiento', 'cantidad_inicial',
        'cantidad_actual', 'costo_unitario', 'version', 'fecha_ingreso', 'estado', 'motivo_bloqueo', 'bloqueado_at',
        'bloqueado_por', 'created_at', 'updated_at',
    ]],
    'movimientos_inventario' => ['movimientos_inventario', [
        'id', 'drogueria_id', 'producto_id', 'lote_id', 'tipo', 'cantidad', 'saldo_anterior', 'saldo_nuevo', 'motivo',
        'documento_tipo', 'documento_id', 'user_id', 'correlation_id', 'created_at',
    ]],
]);

it('un movimiento no se modifica ni se borra, ni por el modelo ni con SQL escrito a mano', function () {
    $movimiento = MovimientoInventario::sole();

    expect(fn () => $movimiento->forceFill(['cantidad' => 99])->save())->toThrow(MovimientoInmutable::class)
        ->and(fn () => $movimiento->delete())->toThrow(MovimientoInmutable::class)
        ->and(fn () => DB::table('movimientos_inventario')->update(['cantidad' => 99]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('movimientos_inventario')->delete())->toThrow(QueryException::class);

    expect(DB::table('movimientos_inventario')->value('cantidad'))->toBe(10);
});

it('un movimiento que no cuadra no se guarda', function () {
    expect(fn () => (new MovimientoInventario)->forceFill([
        'producto_id' => $this->producto->id, 'lote_id' => $this->lote->id, 'tipo' => 'salida_venta',
        'cantidad' => 3, 'saldo_anterior' => 10, 'saldo_nuevo' => 8, 'user_id' => $this->recibe->id,
    ])->save())->toThrow(MovimientoInmutable::class);
});

it('la base no deja un lote con unidades negativas, aunque alguien se salte el FEFO, ni sin modo estricto', function (string $modo) {
    DB::statement('SET SESSION sql_mode = ?', [$modo]);

    // Un literal, como lo guarda Eloquent tras calcular el saldo en PHP. Una
    // resta en SQL no serviría: MySQL la rechaza siempre en una columna sin signo.
    try {
        expect(fn () => DB::table('lotes')->where('id', $this->lote->id)->update(['cantidad_actual' => -1]))
            ->toThrow(QueryException::class);
    } finally {
        DB::statement("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    }

    expect($this->lote->fresh()->cantidad_actual)->toBe(10);
})->with([
    'modo estricto' => 'STRICT_TRANS_TABLES',
    'sin modo estricto' => '',
]);

it('un movimiento no puede decir otro producto que el de su lote', function () {
    $otroProducto = Producto::factory()->create();

    expect(fn () => (new MovimientoInventario)->forceFill([
        'producto_id' => $otroProducto->id, 'lote_id' => $this->lote->id, 'tipo' => 'ajuste_negativo',
        'cantidad' => 1, 'saldo_anterior' => 10, 'saldo_nuevo' => 9, 'user_id' => $this->recibe->id,
    ])->save())->toThrow(QueryException::class);
});

it('la misma venta no descuenta dos veces el mismo lote, ni escribiendo a mano', function () {
    $salida = ['drogueria_id' => $this->drogueria->id, 'producto_id' => $this->producto->id, 'lote_id' => $this->lote->id,
        'tipo' => 'salida_venta', 'cantidad' => 1, 'saldo_anterior' => 10, 'saldo_nuevo' => 9,
        'documento_tipo' => 'venta_mostrador', 'documento_id' => 'POS-9', 'user_id' => $this->recibe->id,
        'correlation_id' => '11111111-1111-1111-1111-111111111111'];

    DB::table('movimientos_inventario')->insert($salida);

    expect(fn () => DB::table('movimientos_inventario')->insert(array_merge($salida, ['saldo_anterior' => 9, 'saldo_nuevo' => 8])))
        ->toThrow(QueryException::class, 'movimientos_documento_unico');
});

it('un movimiento escrito a mano sin correlation_id no entra', function () {
    $sinCorrelation = ['drogueria_id' => $this->drogueria->id, 'producto_id' => $this->producto->id, 'lote_id' => $this->lote->id,
        'tipo' => 'salida_venta', 'cantidad' => 1, 'saldo_anterior' => 10, 'saldo_nuevo' => 9, 'user_id' => $this->recibe->id];

    expect(fn () => DB::table('movimientos_inventario')->insert($sinCorrelation))->toThrow(QueryException::class, 'correlation_id');
});

it('un lote agotado no puede tener unidades', function () {
    expect(fn () => DB::table('lotes')->where('id', $this->lote->id)->update(['estado' => 'agotado']))
        ->toThrow(QueryException::class);
});

it('un lote no puede ser de un producto ni de un proveedor de otra droguería', function () {
    $otra = Drogueria::factory()->create();
    $productoAjeno = Producto::factory()->deDrogueria($otra)->create();
    $proveedorAjeno = Proveedor::factory()->deDrogueria($otra)->create();

    expect(fn () => Lote::factory()->deProducto($productoAjeno->id, $this->drogueria->id)->create(['proveedor_id' => $this->proveedor->id]))
        ->toThrow(QueryException::class)
        ->and(fn () => Lote::factory()->deProducto($this->producto->id, $this->drogueria->id)->create(['proveedor_id' => $proveedorAjeno->id]))
        ->toThrow(QueryException::class);
});

it('no se borra un producto, un proveedor ni un lote que tienen movimientos', function () {
    expect(fn () => DB::table('lotes')->where('id', $this->lote->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('proveedores')->where('id', $this->proveedor->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('productos')->where('id', $this->producto->id)->delete())->toThrow(QueryException::class);
});
