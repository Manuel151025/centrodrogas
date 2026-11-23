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

    /** Horas después de terminada en las que una importación se puede deshacer (HU-05.4, RF05-11). */
    public const PLAZO_PARA_DESHACER = 24;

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
            'deshacer_at' => 'immutable_datetime',
            'proveedor_id' => 'integer',
            'encabezados' => 'array',
            'deshecha_at' => 'immutable_datetime',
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

    /**
     * Lo mismo para importarla (HU-05.3) o deshacerla (HU-05.4): cada tramo
     * toca `updated_at`.
     */
    public function importacionDetenida(): bool
    {
        return in_array($this->estado, [EstadoImportacion::Importando, EstadoImportacion::Deshaciendo], true)
            && $this->updated_at !== null
            && $this->updated_at->lt(now()->subMinutes(self::SIN_AVANCE));
    }

    /** Importada hace menos de 24 horas, y sin deshacer (HU-05.4). */
    public function sePuedeDeshacer(): bool
    {
        return $this->estado === EstadoImportacion::Importada
            && $this->terminado_at !== null
            && $this->terminado_at->gt(now()->subHours(self::PLAZO_PARA_DESHACER));
    }
}
