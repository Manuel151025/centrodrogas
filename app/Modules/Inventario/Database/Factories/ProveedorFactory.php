<?php

namespace App\Modules\Inventario\Database\Factories;

use App\Modules\Inventario\Data\Nit;
use App\Modules\Inventario\Enums\FormatoListaProveedor;
use App\Modules\Inventario\Models\Proveedor;
use App\Support\Tenancy\Drogueria;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * Sin estados, un proveedor activo de la droguería actual, sin autorizar, con
 * un NIT de dígito de verificación correcto. Para recibirle, `autorizado()`.
 *
 * @extends Factory<Proveedor>
 */
class ProveedorFactory extends Factory
{
    protected $model = Proveedor::class;

    public function definition(): array
    {
        $numero = (string) fake()->unique()->numberBetween(800_000_000, 999_999_999);

        return [
            'nombre' => fake()->randomElement(['Drogueros del Sur', 'Distribuidora Caquetá', 'Copidrogas', 'Coopidrogas']).' '.fake()->lastName(),
            'nit' => $numero.'-'.Nit::digitoDe($numero),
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

    /**
     * Autorizado por un usuario que crea la factory (el modelo de usuario es
     * de Identidad: se pide al proveedor de autenticación, no se importa).
     */
    public function autorizado(?string $vence = null, ?int $por = null): static
    {
        return $this->state(fn (array $atributos) => [
            'autorizado_at' => now(),
            'autorizado_por' => $por ?? (Auth::guard('web')->getProvider()->getModel())::factory(),
            'autorizacion_soporte' => 'Concepto sanitario favorable, acta de prueba',
            'autorizacion_vence' => $vence,
        ]);
    }
}
