<?php

namespace App\Modules\Identidad\Database\Factories;

use App\Modules\Identidad\Enums\TipoPersonalSanitario;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Sin estados, un registro de regente vigente por un año más.
 *
 * @extends Factory<PersonalSanitario>
 */
class PersonalSanitarioFactory extends Factory
{
    protected $model = PersonalSanitario::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'tipo' => TipoPersonalSanitario::Regente,
            'numero_registro' => fake()->unique()->numerify('RF-######'),
            'entidad_expide' => 'Secretaría de Salud del Caquetá',
            'vigencia_hasta' => now()->addYear()->toDateString(),
            'activo' => true,
        ];
    }

    public function vencido(): static
    {
        return $this->state(fn (): array => ['vigencia_hasta' => now()->subDay()->toDateString()]);
    }

    public function inactivo(): static
    {
        return $this->state(['activo' => false]);
    }

    public function vigenteHasta(string $fecha): static
    {
        return $this->state(['vigencia_hasta' => $fecha]);
    }
}
