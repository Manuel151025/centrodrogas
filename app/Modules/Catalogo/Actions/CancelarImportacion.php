<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Models\Importacion;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\Storage;

/**
 * Se cancela una lista subida que no se va a importar (HU-05.1): el archivo
 * se borra y el borrador queda como cancelado. Cancelar dos veces es
 * cancelar una. Lo usan la pantalla (quien la subió se arrepiente) y la
 * limpieza diaria de borradores olvidados, que pasa `userId` null.
 */
final class CancelarImportacion
{
    public function __construct(private readonly Firmante $firmante) {}

    public function handle(int $importacionId, ?int $userId): void
    {
        if ($userId !== null) {
            $this->firmante->exigir($userId, 'Solo el administrador importa listas de productos.', 'productos.crear', 'precios.editar');
        }

        $importacion = Importacion::query()->find($importacionId);
        if ($importacion === null || $importacion->estado !== EstadoImportacion::Borrador) {
            return;
        }

        if ($importacion->archivo_ruta !== null) {
            Storage::disk('local')->delete($importacion->archivo_ruta);
        }
        $importacion->forceFill(['estado' => EstadoImportacion::Cancelada, 'archivo_ruta' => null])->save();
    }
}
