<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Data\PrecioEscrito;
use App\Modules\Catalogo\Exceptions\PrecioRechazado;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Dispensacion\Contracts\DatosProducto;
use App\Modules\Dispensacion\Contracts\Vitrina;
use App\Modules\Dispensacion\MotorReglasDispensacion;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Modules\Shared\Valores\Pesos;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * El administrador cambia el precio de un producto (HU-04.4, RF04-10).
 *
 * - Solo con `precios.editar`, exigido a quien firma.
 * - R05 lo decide el motor, con la fila del maestro bloqueada: si el regente
 *   baja el máximo en ese instante, una operación espera a la otra.
 * - El «precio anterior» (el tachado de una promoción) se le pregunta al
 *   motor como la vitrina de promociones: a un medicamento se la niega (R03;
 *   doc 03 §6.4 pendiente 8). Tiene que ser mayor que el precio: un «antes»
 *   más barato engañaría al cliente.
 * - Bloqueo optimista con `version` (regla 9): si otro guardó antes, no pisa.
 * - El histórico de precios (RF04-12) ES la bitácora: `producto.precio_cambiado`
 *   con lo de antes y lo de después. Guardar sin cambios no hace nada.
 */
final class CambiarPrecio
{
    public function __construct(
        private readonly MotorReglasDispensacion $motor,
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(int $productoId, int $versionVista, string $precio, ?string $precioAnterior, int $userId): Producto
    {
        $this->firmante->exigir($userId, 'Solo el administrador cambia precios.', 'precios.editar');

        $precio = $this->leer($precio, 'precio') ?? throw PrecioRechazado::dato('precio', 'Escriba el precio de venta.');
        $precioAnterior = $this->leer($precioAnterior, 'precioAnterior');

        if ($precioAnterior !== null && ! Pesos::desde($precioAnterior)->superaA(Pesos::desde($precio))) {
            throw PrecioRechazado::dato('precioAnterior', 'El precio anterior tiene que ser mayor que el precio de venta: es el que se muestra tachado. Si no hay promoción, déjelo vacío.');
        }

        return DB::transaction(function () use ($productoId, $versionVista, $precio, $precioAnterior, $userId): Producto {
            $producto = Producto::query()->lockForUpdate()->findOrFail($productoId);
            if ($producto->version !== $versionVista) {
                throw PrecioRechazado::desactualizado();
            }

            $maestro = $producto->catalogo_maestro_id === null ? null : CatalogoMaestro::query()->lockForUpdate()->findOrFail($producto->catalogo_maestro_id);
            $datos = $this->paraElMotor($producto, $maestro, $precio);

            if (! $this->motor->precioPermitido($datos)->permitido) {
                throw PrecioRechazado::dato('precio', 'El precio ('.Pesos::desde($precio)->paraLeer().') supera el precio máximo regulado de este medicamento ('.Pesos::desde((string) $maestro?->precio_maximo_regulado)->paraLeer().').');
            }

            if ($precioAnterior !== null && ! $this->motor->puedeExhibirseEn($datos, Vitrina::Promociones)->permitido) {
                throw PrecioRechazado::dato('precioAnterior', 'Un medicamento no se anuncia en promoción: déjelo sin precio anterior.');
            }

            $antes = ['precio' => $producto->precio, 'precio_anterior' => $producto->precio_anterior];
            $despues = ['precio' => $precio, 'precio_anterior' => $precioAnterior];
            if ($antes == $despues) {
                return $producto;
            }

            $producto->forceFill([...$despues, 'version' => $producto->version + 1])->save();
            $this->bitacora->registrar('producto.precio_cambiado', $userId, 'producto', $producto->id, antes: $antes, despues: $despues);

            return $producto->refresh();
        });
    }

    private function leer(?string $escrito, string $campo): ?string
    {
        try {
            return PrecioEscrito::aTexto($escrito);
        } catch (InvalidArgumentException) {
            throw PrecioRechazado::dato($campo, 'Escriba el valor en pesos, mayor que cero, sin puntos de miles (por ejemplo, 9800 o 9800,50).');
        }
    }

    private function paraElMotor(Producto $producto, ?CatalogoMaestro $maestro, string $precio): DatosProducto
    {
        $maximo = $maestro?->precio_maximo_regulado;

        return new DatosProducto(
            productoId: $producto->id,
            esMedicamento: $maestro !== null,
            condicionVenta: $maestro?->condicion_venta ?? CondicionVenta::VentaLibre,
            clasificado: $maestro === null || ! $maestro->porClasificar(),
            precio: Pesos::desde($precio),
            precioMaximoRegulado: $maximo === null ? null : Pesos::desde((string) $maximo),
        );
    }
}
