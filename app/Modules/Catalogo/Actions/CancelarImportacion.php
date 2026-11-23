<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\ImportacionFila;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Se cancela una lista subida que no se va a importar (HU-05.1): el archivo
 * y su análisis (HU-05.2) se borran, y queda como cancelada. Un análisis en
 * curso que la encuentre cancelada no hace nada. Cancelar dos veces es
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

        // Con la importación bloqueada: un análisis en curso no guarda otro tramo después (AnalizarListaJob).
        $ruta = DB::transaction(function () use ($importacionId): ?string {
            $importacion = Importacion::query()->lockForUpdate()->find($importacionId);
            if ($importacion === null || ! in_array($importacion->estado, [EstadoImportacion::Borrador, EstadoImportacion::Analizando, EstadoImportacion::Analizada, EstadoImportacion::Fallida], true)) {
                return null;
            }
            $ruta = $importacion->archivo_ruta;
            // El análisis tampoco se queda: era de una lista que no se importó.
            ImportacionFila::query()->where('importacion_id', $importacion->id)->delete();
            $importacion->forceFill(['estado' => EstadoImportacion::Cancelada, 'archivo_ruta' => null])->save();

            return $ruta;
        });

        if ($ruta !== null) {
            Storage::disk('local')->delete($ruta);
        }
    }
}
