<?php

namespace App\Modules\Catalogo\Models;

use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Importacion\FormatoLista;
use App\Support\Tenancy\PerteneceADrogueria;
use Illuminate\Database\Eloquent\Model;

/**
 * Una lista de productos subida para importar (M05, HU-05.1). La crean y la
 * cambian las acciones (SubirLista, MapearLista, CancelarImportacion): nada
 * es asignable en masa.
 */
class Importacion extends Model
{
    use PerteneceADrogueria;

    protected $table = 'importaciones';

    protected function casts(): array
    {
        return [
            'formato' => FormatoLista::class,
            'estado' => EstadoImportacion::class,
            'mapeo' => 'array',
            'hojas' => 'array',
            'fila_encabezados' => 'integer',
        ];
    }
}
