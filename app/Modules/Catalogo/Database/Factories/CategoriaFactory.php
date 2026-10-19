<?php

namespace App\Modules\Catalogo\Database\Factories;

use App\Modules\Catalogo\Models\Categoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Sin estados, una categoría activa, no navegable, de la droguería actual.
 *
 * @extends Factory<Categoria>
 */
class CategoriaFactory extends Factory
{
    protected $model = Categoria::class;

    public function definition(): array
    {
        $nombre = fake()->randomElement(['Pañales', 'Aseo personal', 'Cuidado del bebé', 'Cosméticos', 'Bebidas', 'Dispositivos médicos', 'Cuidado oral', 'Protección solar']);

        return [
            'nombre' => $nombre,
            'slug' => Str::slug($nombre).'-'.fake()->unique()->numberBetween(100, 999999),
            'orden' => 0,
            'navegable' => false,
            'activa' => true,
        ];
    }

    public function deDrogueria(Drogueria $drogueria): static
    {
        return $this->state(['drogueria_id' => $drogueria->id]);
    }

    public function navegable(): static
    {
        return $this->state(['navegable' => true]);
    }
}
