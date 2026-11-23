<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Exceptions\ActaInmutable;
use App\Support\Tenancy\PerteneceADrogueria;
use App\Support\Trazabilidad\CorrelationId;
use Illuminate\Database\Eloquent\Model;

/**
 * El cierre del inventario inicial de la droguería (HU-05.7, ADR-16): lo
 * firma el regente cuando terminó de contar, una vez y para siempre. Después,
 * lo que llega entra por la recepción y las diferencias, con un ajuste.
 * Inmutable.
 */
class CierreInventarioInicial extends Model
{
    use PerteneceADrogueria;

    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'drogueria_id';

    protected $table = 'cierres_inventario_inicial';

    protected static function booted(): void
    {
        static::creating(function (CierreInventarioInicial $cierre): void {
            $cierre->correlation_id ??= CorrelationId::actual();
        });
        static::updating(fn () => throw ActaInmutable::alModificar());
        static::deleting(fn () => throw ActaInmutable::alBorrar());
    }

    protected function casts(): array
    {
        return ['cerrado_at' => 'immutable_datetime', 'cerrado_por' => 'integer'];
    }
}
