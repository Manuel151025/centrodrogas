<?php

namespace App\Modules\Inventario\Database\Factories;

use App\Modules\Inventario\Enums\FormatoListaProveedor;
use App\Modules\Inventario\Models\Proveedor;
use App\Support\Tenancy\Drogueria;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Sin estados, un proveedor activo de la droguería actual.
 *
 * @extends Factory<Proveedor>
 */
class ProveedorFactory extends Factory
{
    protected $model = Proveedor::class;

    public function definition(): array
    {
        return [
            'nombre' => fake()->randomElement(['Drogueros del Sur', 'Distribuidora Caquetá', 'Copidrogas', 'Coopidrogas']).' '.fake()->lastName(),
            'nit' => fake()->unique()->numerify('9########-#'),
            'formato_lista' => FormatoListaProveedor::Excel,
            'activo' => true,
        ];
    }

    public function deDrogueria(Drogueria $drogueria): static
    {
        return $this->state(['drogueria_id' => $drogueria->id]);
    }

    public function inactivo(): static
    {
        return $this->state(['activo' => false]);
    }
}
