<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Exceptions\ActaInmutable;
use App\Support\Tenancy\PerteneceADrogueria;
use App\Support\Trazabilidad\CorrelationId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * La cabecera del acta de baja por vencimiento (HU-04.7): a qué gestor de
 * residuos se entregó, con qué certificado, cuándo y quién la firmó.
 * Inmutable, en el modelo y en la base.
 */
class ActaBaja extends Model
{
    use PerteneceADrogueria;

    public const UPDATED_AT = null;

    protected $table = 'actas_baja';

    protected static function booted(): void
    {
        static::creating(function (ActaBaja $acta): void {
            $acta->correlation_id ??= CorrelationId::actual();
        });
        static::updating(fn () => throw ActaInmutable::alModificar());
        static::deleting(fn () => throw ActaInmutable::alBorrar());
    }

    protected function casts(): array
    {
        return ['entregado_el' => 'immutable_date', 'firmado_por' => 'integer'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ActaBajaItem::class);
    }
}
