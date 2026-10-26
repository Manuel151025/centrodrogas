<?php

namespace App\Modules\Identidad\Database\Factories;

use App\Modules\Identidad\Models\User;
use App\Support\Tenancy\Drogueria;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Sin estados, crea un cliente (`drogueria_id` nulo). Para personal,
 * `deDrogueria()`.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'nombre' => fake()->firstName(),
            'apellidos' => fake()->lastName().' '.fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'telefono' => fake()->unique()->numerify('3#########'),
            'password' => static::$password ??= Hash::make('password'),
            'email_verified_at' => now(),
            'mayoria_edad_declarada_at' => now(),
            'activo' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function deDrogueria(Drogueria $drogueria): static
    {
        return $this->state(['drogueria_id' => $drogueria->id]);
    }
}
