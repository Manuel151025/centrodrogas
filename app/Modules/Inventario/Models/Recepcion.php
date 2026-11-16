<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Exceptions\ActaInmutable;
use App\Support\Tenancy\PerteneceADrogueria;
use App\Support\Trazabilidad\CorrelationId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * La cabecera del acta de recepción técnica (HU-04.3): qué proveedor, con qué
 * factura, quién recibió y cuándo. Inmutable, en el modelo y en la base.
 */
class Recepcion extends Model
{
    use PerteneceADrogueria;

    public const UPDATED_AT = null;

    protected $table = 'recepciones';

    protected static function booted(): void
    {
        static::creating(function (Recepcion $recepcion): void {
            $recepcion->correlation_id ??= CorrelationId::actual();
        });
        static::updating(fn () => throw ActaInmutable::alModificar());
        static::deleting(fn () => throw ActaInmutable::alBorrar());
    }

    protected function casts(): array
    {
        return ['recibida_at' => 'immutable_datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(RecepcionItem::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }
}
