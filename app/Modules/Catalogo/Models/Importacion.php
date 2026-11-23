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

    /** Minutos sin avanzar tras los que un análisis se da por detenido. */
    public const SIN_AVANCE = 10;

    protected $table = 'importaciones';

    protected function casts(): array
    {
        return [
            'formato' => FormatoLista::class,
            'estado' => EstadoImportacion::class,
            'mapeo' => 'array',
            'hojas' => 'array',
            'fila_encabezados' => 'integer',
            'filas_analizadas' => 'integer',
            'analisis' => 'integer',
            'confirmado_at' => 'immutable_datetime',
            'terminado_at' => 'immutable_datetime',
        ];
    }

    /**
     * Un análisis que no avanza desde hace un rato (cada tramo guardado toca
     * `updated_at`): el worker se cayó o el job se perdió. Se puede volver a
     * lanzar (AnalizarLista).
     */
    public function analisisDetenido(): bool
    {
        return $this->estado === EstadoImportacion::Analizando
            && $this->updated_at !== null
            && $this->updated_at->lt(now()->subMinutes(self::SIN_AVANCE));
    }

    /** Lo mismo para la importación (HU-05.3): cada tramo importado toca `updated_at`. */
    public function importacionDetenida(): bool
    {
        return $this->estado === EstadoImportacion::Importando
            && $this->updated_at !== null
            && $this->updated_at->lt(now()->subMinutes(self::SIN_AVANCE));
    }
}
