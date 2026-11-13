<?php

namespace App\Modules\Catalogo\Database\Factories;

use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Shared\Enums\CondicionVenta;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Sin estados, un medicamento ya clasificado por el regente: venta libre, sin
 * cadena de frío ni precio regulado, con el registro vigente.
 *
 * @extends Factory<CatalogoMaestro>
 */
class CatalogoMaestroFactory extends Factory
{
    protected $model = CatalogoMaestro::class;

    public function definition(): array
    {
        $principio = fake()->randomElement(['ACETAMINOFEN', 'IBUPROFENO', 'LORATADINA', 'LOSARTAN', 'METFORMINA', 'OMEPRAZOL']);

        return [
            'cum' => fake()->unique()->numerify('########-#'),
            'registro_sanitario' => fake()->numerify('INVIMA 20##M-00#####'),
            'expediente_invima' => fake()->numerify('########'),
            'nombre_comercial' => $principio.' '.fake()->randomElement(['MK', 'GENFAR', 'LA SANTE', 'TECNOQUIMICAS']),
            'principio_activo' => $principio,
            'concentracion' => fake()->randomElement(['500 mg', '400 mg', '10 mg', '50 mg', '850 mg', '20 mg']),
            'forma_farmaceutica' => 'TABLETA',
            'via_administracion' => 'ORAL',
            'presentacion_comercial' => 'CAJA X '.fake()->randomElement([10, 20, 30]).' TABLETAS',
            'laboratorio' => fake()->company(),
            'titular_registro' => fake()->company(),
            'condicion_venta' => CondicionVenta::VentaLibre,
            'codigo_atc' => null,
            'requiere_cadena_frio' => false,
            'precio_maximo_regulado' => null,
            'estado_registro' => 'Vigente',
            'vence_registro' => now()->addYears(3)->toDateString(),
            'estado_cum' => 'Activo',
            'clasificado_at' => now(),
        ];
    }

    /** Como lo deja la importación del INVIMA: bajo fórmula, con frío, sin clasificar. */
    public function porClasificar(): static
    {
        return $this->state([
            'condicion_venta' => CondicionVenta::BajoFormula,
            'requiere_cadena_frio' => true,
            'clasificado_at' => null,
        ]);
    }

    public function condicion(CondicionVenta $condicion): static
    {
        return $this->state(['condicion_venta' => $condicion]);
    }

    public function refrigerado(): static
    {
        return $this->state(['requiere_cadena_frio' => true]);
    }

    public function conPrecioMaximo(string $precio): static
    {
        return $this->state(['precio_maximo_regulado' => $precio]);
    }
}
