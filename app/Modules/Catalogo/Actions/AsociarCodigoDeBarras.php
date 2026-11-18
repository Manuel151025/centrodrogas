<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Contracts\CodigoRechazado;
use App\Modules\Catalogo\Data\Gtin;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Producto;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Asocia el código de barras de una caja a un producto (HU-03.4), la primera
 * vez que llega. Lo hace quien recibe mercancía (decisión del propietario):
 * por eso exige `inventario.registrar_entrada`, el permiso de recibir. Si
 * queda mal, el regente o el administrador lo quitan (QuitarCodigoDeBarras).
 *
 * - Un medicamento se asocia por su maestro; lo demás, por el producto.
 * - Un código que ya es de otro producto se rechaza y dice de cuál. El mismo
 *   código al mismo destino no hace nada: escanear dos veces no es un error.
 * - Queda quién lo asoció, en la fila y en la bitácora.
 */
final class AsociarCodigoDeBarras
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(string $leido, int $productoId, int $userId): CodigoBarras
    {
        $this->firmante->exigir($userId, 'Solo quien recibe mercancía asocia códigos de barras.', 'inventario.registrar_entrada');

        try {
            $codigo = Gtin::desde($leido)->canonico;
        } catch (InvalidArgumentException $error) {
            throw CodigoRechazado::invalido($error->getMessage());
        }

        $producto = Producto::query()->with('maestro')->find($productoId) ?? throw CodigoRechazado::productoAjeno();
        $destino = $producto->esMedicamento()
            ? ['catalogo_maestro_id' => $producto->catalogo_maestro_id, 'producto_id' => null]
            : ['catalogo_maestro_id' => null, 'producto_id' => $producto->id];

        try {
            return DB::transaction(function () use ($codigo, $destino, $userId): CodigoBarras {
                $existente = CodigoBarras::query()->where('codigo', $codigo)->first();
                if ($existente !== null) {
                    return $this->mismoDestino($existente, $destino);
                }

                $nuevo = (new CodigoBarras)->forceFill(['codigo' => $codigo, ...$destino, 'asociado_por' => $userId]);
                $nuevo->save();

                $this->bitacora->registrar('codigo_barras.asociado', $userId, 'codigo_barras', $nuevo->id, despues: ['codigo' => $codigo, ...$destino]);

                return $nuevo;
            });
        } catch (UniqueConstraintViolationException) {
            // Otro lo asoció en ese instante. Si esta acción corre dentro de
            // otra transacción, la fila del otro puede no verse todavía.
            $delOtro = CodigoBarras::query()->where('codigo', $codigo)->first()
                ?? throw CodigoRechazado::invalido('Otra persona acaba de asociar ese código: vuelva a pasar el lector.');

            return $this->mismoDestino($delOtro, $destino);
        }
    }

    /** @param array{catalogo_maestro_id: ?int, producto_id: ?int} $destino */
    private function mismoDestino(CodigoBarras $existente, array $destino): CodigoBarras
    {
        if ($existente->catalogo_maestro_id === $destino['catalogo_maestro_id'] && $existente->producto_id === $destino['producto_id']) {
            return $existente;
        }

        throw CodigoRechazado::deOtro($existente->paraLeer(), $existente->nombreDelDestino());
    }
}
