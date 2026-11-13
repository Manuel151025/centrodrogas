<?php

namespace App\Modules\Catalogo\Models;

use App\Modules\Catalogo\Database\Factories\CategoriaFactory;
use App\Support\Tenancy\PerteneceADrogueria;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Categoría de la tienda (doc 03 §6.4).
 *
 * `navegable` es vitrina: que una categoría se muestre no decide que sus
 * productos se muestren. R03 la aplica el motor sobre cada producto.
 */
#[UseFactory(CategoriaFactory::class)]
class Categoria extends Model
{
    use HasFactory, PerteneceADrogueria;

    protected $table = 'categorias';

    protected $fillable = ['nombre', 'slug', 'parent_id', 'orden', 'icono', 'navegable', 'activa'];

    /**
     * La categoría de los medicamentos (HU-04.1) nunca es navegable: ningún
     * medicamento se ofrece por categorías (R03, decisión del propietario).
     * La regla de exhibición la aplica el motor producto por producto; esto
     * evita además que «Medicamentos» aparezca en el menú de la tienda.
     */
    protected static function booted(): void
    {
        static::saving(function (Categoria $categoria): void {
            if ($categoria->slug === 'medicamentos' && $categoria->navegable) {
                throw new LogicException('La categoría de los medicamentos no puede ser navegable: los medicamentos solo aparecen al buscarlos (R03).');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'navegable' => 'boolean',
            'activa' => 'boolean',
        ];
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }
}
