<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Exceptions\ActaInmutable;
use App\Support\Tenancy\PerteneceADrogueria;
use Illuminate\Database\Eloquent\Model;

/**
 * Un lote del acta del inventario inicial (HU-05.7): con copia de lo que era
 * (nombre, registro sanitario), si fue apto y, si no, por qué. Inmutable.
 */
class InventarioInicialItem extends Model
{
    use PerteneceADrogueria;

    public const UPDATED_AT = null;

    public const APTO = 'apto';

    public const NO_APTO = 'no_apto';

    protected $table = 'inventario_inicial_items';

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
            'registro_vigente' => 'boolean',
            'lote_id' => 'integer',
        ];
    }
}
