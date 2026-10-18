<?php

namespace App\Support\Tenancy;

use App\Support\Database\Factories\DrogueriaFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * El establecimiento. No lleva global scope: es la droguería misma, no un
 * dato que pertenezca a una.
 */
#[UseFactory(DrogueriaFactory::class)]
class Drogueria extends Model
{
    use HasFactory;

    protected $table = 'droguerias';

    protected $fillable = [
        'nombre', 'razon_social', 'nit', 'direccion', 'telefono', 'whatsapp', 'email',
        'ciudad', 'departamento', 'url_verificacion_ets', 'concepto_sanitario_numero',
        'concepto_sanitario_vence', 'logo', 'activa',
    ];

    protected function casts(): array
    {
        return [
            'concepto_sanitario_vence' => 'immutable_date',
            'activa' => 'boolean',
        ];
    }
}
