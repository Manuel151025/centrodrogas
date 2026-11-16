<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Enums\ResultadoRecepcion;
use App\Modules\Inventario\Exceptions\ActaInmutable;
use App\Support\Tenancy\PerteneceADrogueria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un lote revisado en la recepción técnica, con lo verificado y el resultado.
 * Aceptado: apunta al lote que creó. Rechazado: no hay lote, hay motivo (la
 * constancia del rechazo). Inmutable, en el modelo y en la base.
 */
class RecepcionItem extends Model
{
    use PerteneceADrogueria;

    public const UPDATED_AT = null;

    protected $table = 'recepcion_items';

    protected static function booted(): void
    {
        static::updating(fn () => throw ActaInmutable::alModificar());
        static::deleting(fn () => throw ActaInmutable::alBorrar());
    }

    protected function casts(): array
    {
        return [
            'fecha_vencimiento' => 'immutable_date',
            'vencimiento_solo_mes' => 'boolean',
            'cantidad' => 'integer',
            'costo_unitario' => 'decimal:2',
            'empaque_bueno' => 'boolean',
            'temperatura_llegada' => 'decimal:1',
            'requeria_frio' => 'boolean',
            'registro_vence' => 'immutable_date',
            'registro_vigente' => 'boolean',
            'resultado' => ResultadoRecepcion::class,
        ];
    }

    public function recepcion(): BelongsTo
    {
        return $this->belongsTo(Recepcion::class);
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }
}
