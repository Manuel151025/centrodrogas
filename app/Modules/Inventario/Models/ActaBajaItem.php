<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Exceptions\ActaInmutable;
use App\Support\Tenancy\PerteneceADrogueria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un lote dado de baja por vencimiento, con copia de lo que era (HU-04.7).
 * Inmutable, en el modelo y en la base.
 */
class ActaBajaItem extends Model
{
    use PerteneceADrogueria;

    public const UPDATED_AT = null;

    protected $table = 'acta_baja_items';

    protected static function booted(): void
    {
        static::updating(fn () => throw ActaInmutable::alModificar());
        static::deleting(fn () => throw ActaInmutable::alBorrar());
    }

    protected function casts(): array
    {
        return [
            'fecha_vencimiento' => 'immutable_date',
            'cantidad' => 'integer',
            'costo_unitario' => 'decimal:2',
        ];
    }

    public function acta(): BelongsTo
    {
        return $this->belongsTo(ActaBaja::class, 'acta_baja_id');
    }
}
