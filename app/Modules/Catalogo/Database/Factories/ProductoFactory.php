<?php

namespace App\Modules\Catalogo\Database\Factories;

use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Sin estados, un producto no farmacéutico, sin publicar, de la droguería
 * actual y en una categoría de esa misma droguería. Para un medicamento,
 * `medicamento()`.
 *
 * @extends Factory<Producto>
 */
class ProductoFactory extends Factory
{
    protected $model = Producto::class;

    public function definition(): array
    {
        $nombre = fake()->randomElement(['Pañales etapa 3', 'Pañitos húmedos', 'Crema antipañalitis', 'Shampoo infantil', 'Agua sin gas 600 ml', 'Cepillo dental suave']);

        return [
            'nombre' => $nombre,
            'slug' => Str::slug($nombre).'-'.fake()->unique()->numberBetween(100, 999999),
            // La categoría nace en la droguería del producto: nunca en otra.
            'categoria_id' => fn (array $atributos) => Categoria::factory()->state(['drogueria_id' => $atributos['drogueria_id'] ?? null]),
            'marca' => fake()->randomElement(['Winny', 'Pequeñín', 'Johnson\'s', 'Colgate', 'Cristal']),
            'presentacion' => fake()->randomElement(['Paquete x 30', 'Frasco 400 ml', 'Unidad']),
            'precio' => fake()->numberBetween(15, 900).'00.00',
            'precio_anterior' => null,
            'imagen_principal' => null,
            'publicado' => false,
            'permite_domicilio' => true,
            'destacable' => false,
            // created_by es obligatorio (HU-04.2). El modelo de usuario es de
            // Identidad: se pide al proveedor de autenticación, no se importa.
            // Es personal de la misma droguería del producto, no un cliente.
            'created_by' => function (array $atributos) {
                $modeloDeUsuario = Auth::guard('web')->getProvider()->getModel();

                return $modeloDeUsuario::factory()->state(['drogueria_id' => $atributos['drogueria_id'] ?? app(DrogueriaActual::class)->id()]);
            },
        ];
    }

    public function creadoPor(int $userId): static
    {
        return $this->state(['created_by' => $userId]);
    }

    public function deDrogueria(Drogueria $drogueria): static
    {
        return $this->state(['drogueria_id' => $drogueria->id]);
    }

    public function medicamento(CondicionVenta $condicion = CondicionVenta::VentaLibre): static
    {
        return $this->state(['catalogo_maestro_id' => CatalogoMaestro::factory()->condicion($condicion)]);
    }

    public function deMaestro(CatalogoMaestro $maestro): static
    {
        return $this->state(['catalogo_maestro_id' => $maestro->id]);
    }

    public function publicado(): static
    {
        return $this->state(['publicado' => true]);
    }
}
