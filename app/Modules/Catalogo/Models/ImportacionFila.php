<?php

namespace App\Modules\Catalogo\Models;

use App\Modules\Catalogo\Enums\AccionDeFila;
use App\Modules\Catalogo\Enums\ResultadoDeFila;
use App\Support\Tenancy\PerteneceADrogueria;
use Illuminate\Database\Eloquent\Model;

/**
 * Lo que haría una fila de una lista al importarla (HU-05.2). La escribe el
 * análisis (AnalizarListaJob) y la cambia el administrador al resolver una
 * fila en revisión. Nada es asignable en masa.
 */
class ImportacionFila extends Model
{
    use PerteneceADrogueria;

    protected $table = 'importacion_filas';

    protected function casts(): array
    {
        return [
            'accion' => AccionDeFila::class,
            'valores' => 'array',
            'originales' => 'array',
            'errores' => 'array',
            'parecidos' => 'array',
            'precio_actual' => 'decimal:2',
            'numero' => 'integer',
            'resuelto_at' => 'immutable_datetime',
            'resultado' => ResultadoDeFila::class,
            'creo_producto' => 'boolean',
            'codigo_asociado' => 'boolean',
            'precio_antes' => 'decimal:2',
        ];
    }
}
