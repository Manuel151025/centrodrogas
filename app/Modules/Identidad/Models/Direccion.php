<?php

namespace App\Modules\Identidad\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Dirección de entrega de un cliente (doc 03 §6.3).
 *
 * Es un dato personal: no va completa a ningún log (doc 03 §10).
 */
class Direccion extends Model
{
    use SoftDeletes;

    protected $table = 'direcciones';

    protected $fillable = [
        'alias', 'direccion', 'complemento', 'barrio', 'zona_domicilio_id',
        'latitud', 'longitud', 'telefono_contacto', 'indicaciones', 'es_principal',
    ];

    protected function casts(): array
    {
        return [
            'latitud' => 'decimal:7',
            'longitud' => 'decimal:7',
            'es_principal' => 'boolean',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
