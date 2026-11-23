<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Inventario\Contracts\ConsultaProveedores;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\DB;

/**
 * Dice de qué proveedor es una lista que todavía se está mapeando (HU-05.5):
 * quien eligió el archivo antes que el proveedor no tiene que descartarla y
 * subirla otra vez. Un proveedor activo de la droguería, o ninguno. Cambiarlo
 * no cambia el mapeo: la pantalla ofrece la plantilla del nuevo.
 */
final class ElegirProveedorDeLista
{
    public function __construct(
        private readonly Firmante $firmante,
        private readonly ConsultaProveedores $proveedores,
    ) {}

    /** @throws ListaRechazada */
    public function handle(int $importacionId, ?int $proveedorId, int $userId): void
    {
        $this->firmante->exigir($userId, 'Solo el administrador importa listas de productos.', 'productos.crear', 'precios.editar');
        if ($proveedorId !== null && ! array_key_exists($proveedorId, $this->proveedores->activos())) {
            throw ListaRechazada::dato('proveedor', 'Elija uno de los proveedores de la lista.');
        }

        DB::transaction(function () use ($importacionId, $proveedorId): void {
            $importacion = Importacion::query()->lockForUpdate()->find($importacionId);
            if ($importacion === null || ! $importacion->estado->editable() || $importacion->archivo_ruta === null) {
                throw ListaRechazada::archivo('La lista cambió mientras tanto (se está analizando o se canceló): recargue la página.');
            }
            $importacion->forceFill(['proveedor_id' => $proveedorId])->save();
        });
    }
}
