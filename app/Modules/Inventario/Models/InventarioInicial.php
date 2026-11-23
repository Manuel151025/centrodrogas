<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Exceptions\ActaInmutable;
use App\Support\Tenancy\PerteneceADrogueria;
use App\Support\Trazabilidad\CorrelationId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * La cabecera del acta del inventario inicial (HU-05.7, ADR-16): quién la
 * firmó, con qué registro sanitario y cuándo. Inmutable, en el modelo y en
 * la base.
 */
class InventarioInicial extends Model
{
    use PerteneceADrogueria;

    public const UPDATED_AT = null;

    protected $table = 'inventarios_iniciales';

    protected static function booted(): void
    {
        static::creating(function (InventarioInicial $acta): void {
            $acta->correlation_id ??= CorrelationId::actual();
        });
        static::updating(fn () => throw ActaInmutable::alModificar());
        static::deleting(fn () => throw ActaInmutable::alBorrar());
    }

    protected function casts(): array
    {
        return ['registrado_at' => 'immutable_datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventarioInicialItem::class);
    }
}
