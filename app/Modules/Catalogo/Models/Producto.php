<?php

namespace App\Modules\Catalogo\Models;

use App\Modules\Catalogo\Database\Factories\ProductoFactory;
use App\Support\Tenancy\PerteneceADrogueria;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un producto que vende una droguería (doc 03 §6.4): un medicamento enlazado
 * al maestro INVIMA, o un producto no farmacéutico, sin maestro.
 *
 * Fuera de `$fillable` queda lo que decide una regla: `publicado` (R01),
 * `destacable` (R03) y `catalogo_maestro_id`, que trae la condición de venta.
 * Los cambia una acción que pregunta al motor, nunca un formulario.
 *
 * Sin stock: es de Inventario (ADR-11, propuesta).
 */
#[UseFactory(ProductoFactory::class)]
class Producto extends Model
{
    use HasFactory, PerteneceADrogueria, SoftDeletes;

    protected $table = 'productos';

    protected $fillable = [
        'nombre', 'slug', 'categoria_id', 'marca', 'presentacion', 'precio', 'precio_anterior',
        'imagen_principal', 'permite_domicilio',
    ];

    /** Sin esto, un producto recién creado tendría `version` nula hasta recargarlo. */
    protected $attributes = ['version' => 0];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'precio' => 'decimal:2',
            'precio_anterior' => 'decimal:2',
            'publicado' => 'boolean',
            'permite_domicilio' => 'boolean',
            'destacable' => 'boolean',
        ];
    }

    public function maestro(): BelongsTo
    {
        return $this->belongsTo(CatalogoMaestro::class, 'catalogo_maestro_id');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    /**
     * La definición de "medicamento", en sus dos formas, juntas para que
     * cambien juntas: es medicamento quien está enlazado al maestro INVIMA.
     * esMedicamento() para un producto ya cargado; scopeNoFarmaceuticos()
     * para preguntarle a la base.
     */
    public function esMedicamento(): bool
    {
        return $this->catalogo_maestro_id !== null;
    }

    public function scopeNoFarmaceuticos(Builder $consulta): void
    {
        $consulta->whereNull('catalogo_maestro_id');
    }

    /**
     * El mismo no farmacéutico: nombre, marca y presentación iguales; sin
     * marca o sin presentación, también sin ellas. Una sola definición para
     * el análisis de una lista y su importación (HU-05.2 y HU-05.3).
     */
    public function scopeMismoNoFarmaceutico(Builder $consulta, string $nombre, ?string $marca, ?string $presentacion): void
    {
        $consulta->noFarmaceuticos()
            ->where('nombre', $nombre)
            ->when($marca === null, fn (Builder $q) => $q->whereNull('marca'), fn (Builder $q) => $q->where('marca', $marca))
            ->when($presentacion === null, fn (Builder $q) => $q->whereNull('presentacion'), fn (Builder $q) => $q->where('presentacion', $presentacion));
    }
}
