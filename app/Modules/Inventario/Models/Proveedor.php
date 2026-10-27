<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Database\Factories\ProveedorFactory;
use App\Modules\Inventario\Enums\FormatoListaProveedor;
use App\Support\Tenancy\PerteneceADrogueria;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A quién le compra la droguería (doc 03 §6.5). */
#[UseFactory(ProveedorFactory::class)]
class Proveedor extends Model
{
    use HasFactory, PerteneceADrogueria;

    protected $table = 'proveedores';

    protected $fillable = ['nombre', 'nit', 'contacto', 'telefono', 'email', 'formato_lista', 'dias_entrega', 'activo'];

    protected function casts(): array
    {
        return [
            'formato_lista' => FormatoListaProveedor::class,
            'dias_entrega' => 'integer',
            'activo' => 'boolean',
        ];
    }
}
