<?php

namespace App\Modules\Catalogo\Models;

use App\Support\Tenancy\PerteneceADrogueria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lo que el regente tiene que saber de un producto suyo cuando el INVIMA
 * cambia el estado de su registro o el producto deja de figurar en el listado
 * de vigentes (HU-03.5). Lo crea la importación; el regente lo marca como
 * visto. Nada es asignable en masa.
 */
class AvisoInvima extends Model
{
    use PerteneceADrogueria;

    public const UPDATED_AT = null;

    public const ESTADO_CAMBIADO = 'estado_cambiado';

    public const AUSENTE = 'ausente';

    protected $table = 'avisos_invima';

    protected function casts(): array
    {
        return [
            'antes_json' => 'array',
            'despues_json' => 'array',
            'visto_at' => 'immutable_datetime',
            'resuelto_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class)->withTrashed();
    }

    public function maestro(): BelongsTo
    {
        return $this->belongsTo(CatalogoMaestro::class, 'catalogo_maestro_id');
    }
}
