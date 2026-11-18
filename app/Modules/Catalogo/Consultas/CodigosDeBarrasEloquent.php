<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Actions\AsociarCodigoDeBarras;
use App\Modules\Catalogo\Contracts\CodigosDeBarras;
use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Contracts\EstadoDeCodigo;
use App\Modules\Catalogo\Contracts\ResultadoDeCodigo;
use App\Modules\Catalogo\Data\Gtin;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Producto;
use InvalidArgumentException;

/** El contrato de los códigos de barras: buscar aquí, asociar por su acción. */
final class CodigosDeBarrasEloquent implements CodigosDeBarras
{
    public function __construct(
        private readonly ConsultaCatalogo $catalogo,
        private readonly AsociarCodigoDeBarras $asociar,
    ) {}

    public function buscar(string $leido): ResultadoDeCodigo
    {
        try {
            $gtin = Gtin::desde($leido);
        } catch (InvalidArgumentException $error) {
            return new ResultadoDeCodigo(EstadoDeCodigo::Invalido, descripcion: $error->getMessage());
        }

        $asociado = CodigoBarras::query()->with(['maestro', 'producto'])->where('codigo', $gtin->canonico)->first();
        if ($asociado === null) {
            return new ResultadoDeCodigo(EstadoDeCodigo::Desconocido, $gtin->paraLeer());
        }

        // Un medicamento se asocia por su maestro: el producto es el activo de esta droguería.
        $productoId = $asociado->producto_id
            ?? Producto::query()->where('catalogo_maestro_id', $asociado->catalogo_maestro_id)->value('id');
        $producto = $productoId === null ? null : $this->catalogo->producto($productoId);

        if ($producto === null) {
            $deQuien = $asociado->nombreDelDestino();

            return new ResultadoDeCodigo(EstadoDeCodigo::NoDisponible, $gtin->paraLeer(), descripcion: $asociado->catalogo_maestro_id !== null
                ? "El código es de «{$deQuien}», que no está activo en la droguería: actívelo primero."
                : "El código es de «{$deQuien}», que se retiró del catálogo. Si ahora es de otro producto, pídale al regente o al administrador que quite el código.");
        }

        return new ResultadoDeCodigo(EstadoDeCodigo::Producto, $gtin->paraLeer(), $producto);
    }

    public function asociar(string $leido, int $productoId, int $userId): void
    {
        $this->asociar->handle($leido, $productoId, $userId);
    }
}
