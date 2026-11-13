<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Exceptions\MovimientoInmutable;
use App\Modules\Shared\Enums\TipoMovimiento;
use App\Support\Tenancy\PerteneceADrogueria;
use App\Support\Trazabilidad\CorrelationId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un movimiento de inventario (doc 03 §6.5, RF04-05). INMUTABLE: el modelo lo
 * impide por Eloquent y los triggers de la tabla, por cualquier otro camino.
 *
 * Al crearse verifica su propia aritmética: saldo nuevo = saldo anterior ±
 * cantidad, según el signo del tipo. Un movimiento que no cuadra no se guarda.
 * Y toma el `correlation_id` de la petición, el job o el comando que lo causa.
 */
class MovimientoInventario extends Model
{
    use PerteneceADrogueria;

    public const UPDATED_AT = null;

    protected $table = 'movimientos_inventario';

    protected static function booted(): void
    {
        static::creating(function (MovimientoInventario $movimiento): void {
            $movimiento->correlation_id ??= CorrelationId::actual();

            $esperado = $movimiento->saldo_anterior + $movimiento->tipo->signo() * $movimiento->cantidad;

            if ($movimiento->cantidad <= 0 || $movimiento->saldo_nuevo !== $esperado) {
                throw MovimientoInmutable::descuadrado($movimiento->saldo_anterior, $movimiento->cantidad, $movimiento->saldo_nuevo);
            }
        });

        static::updating(fn () => throw MovimientoInmutable::alModificar());
        static::deleting(fn () => throw MovimientoInmutable::alBorrar());
    }

    protected function casts(): array
    {
        return [
            'tipo' => TipoMovimiento::class,
            'cantidad' => 'integer',
            'saldo_anterior' => 'integer',
            'saldo_nuevo' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }
}
