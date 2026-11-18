<?php

namespace App\Modules\Inventario\Models;

use App\Support\Tenancy\PerteneceADrogueria;
use Illuminate\Database\Eloquent\Model;

/**
 * Lo que Inventario sabe de un producto además de sus lotes: hoy, su stock
 * mínimo (HU-04.8, ADR-11). Lo vendible no se guarda aquí: sale de los lotes.
 * Nada es asignable en masa: el mínimo lo cambia FijarStockMinimo.
 */
class Existencia extends Model
{
    use PerteneceADrogueria;

    protected $table = 'existencias';

    protected function casts(): array
    {
        return [
            'producto_id' => 'integer',
            'stock_minimo' => 'integer',
            'version' => 'integer',
        ];
    }
}
