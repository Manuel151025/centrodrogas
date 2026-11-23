<?php

namespace App\Modules\Catalogo\Console;

use App\Modules\Catalogo\Actions\CancelarImportacion;
use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Models\Importacion;
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Console\Command;

/**
 * Cancela las listas subidas que quedaron sin importar más de un día
 * (borrador, analizada o con el análisis fallido) y borra su archivo (HU-05.1, riesgo S3-4): una lista de un proveedor no se queda en
 * el servidor porque alguien cerró la pestaña. Corre cada día (routes/console.php).
 */
final class ComandoLimpiarImportaciones extends Command
{
    protected $signature = 'catalogo:limpiar-importaciones';

    protected $description = 'Cancela los borradores de importación de más de un día y borra sus archivos';

    public function handle(DrogueriaActual $actual, CancelarImportacion $cancelar): int
    {
        $limite = now()->subDay();
        $canceladas = 0;

        foreach (Drogueria::query()->pluck('id') as $drogueriaId) {
            $actual->establecer($drogueriaId);
            $viejas = Importacion::query()
                // También un análisis que se quedó «analizando» (el worker se cayó): no avanza desde ayer.
                ->whereIn('estado', [EstadoImportacion::Borrador->value, EstadoImportacion::Analizando->value, EstadoImportacion::Analizada->value, EstadoImportacion::Fallida->value])
                ->where('updated_at', '<', $limite)
                ->pluck('id');
            foreach ($viejas as $id) {
                $cancelar->handle($id, null);
                $canceladas++;
            }
        }

        $this->info($canceladas === 1 ? '1 borrador cancelado.' : "{$canceladas} borradores cancelados.");

        return self::SUCCESS;
    }
}
