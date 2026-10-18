<?php

namespace App\Support\Database\Factories;

use App\Support\Tenancy\Drogueria;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Drogueria> */
class DrogueriaFactory extends Factory
{
    protected $model = Drogueria::class;

    public function definition(): array
    {
        return [
            'nombre' => 'Droguería '.fake()->unique()->lastName(),
            'razon_social' => fake()->company(),
            'nit' => fake()->numerify('#########-#'),
            'ciudad' => 'Florencia',
            'departamento' => 'Caquetá',
            'activa' => true,
        ];
    }
}
