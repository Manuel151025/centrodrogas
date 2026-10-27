<?php

namespace App\Modules\Inventario\Database\Factories;

use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Models\Lote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Un lote disponible de 10 unidades que vence en un año, de un proveedor de la
 * misma droguería. El producto lo pone quien la usa (`deProducto()`): es de
 * Catalogo, y este módulo no importa sus modelos.
 *
 * Crea el lote sin su movimiento de entrada: para probar el FEFO alcanza; el
 * camino real es RegistrarEntrada.
 *
 * @extends Factory<Lote>
 */
class LoteFactory extends Factory
{
    protected $model = Lote::class;

    public function definition(): array
    {
        return [
            'proveedor_id' => fn (array $atributos) => ProveedorFactory::new()->state(['drogueria_id' => $atributos['drogueria_id'] ?? null]),
            'numero_lote' => fake()->unique()->bothify('L##??##'),
            'fecha_vencimiento' => now()->addYear()->toDateString(),
            'cantidad_inicial' => 10,
            'cantidad_actual' => 10,
            'costo_unitario' => '1500.00',
            'fecha_ingreso' => now()->toDateString(),
            'estado' => EstadoLote::Disponible,
        ];
    }

    /** El producto (de Catalogo) y su droguería, para que la clave compuesta cuadre. */
    public function deProducto(int $productoId, int $drogueriaId): static
    {
        return $this->state(['producto_id' => $productoId, 'drogueria_id' => $drogueriaId]);
    }

    public function conUnidades(int $unidades): static
    {
        return $this->state(['cantidad_inicial' => max($unidades, 1), 'cantidad_actual' => $unidades]);
    }

    public function venceEl(string $fecha): static
    {
        return $this->state(['fecha_vencimiento' => $fecha]);
    }

    public function bloqueado(): static
    {
        return $this->state(['estado' => EstadoLote::Bloqueado, 'motivo_bloqueo' => 'Alerta sanitaria de prueba']);
    }
}
