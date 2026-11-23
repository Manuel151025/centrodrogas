<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Jobs\ImportarListaJob;
use App\Modules\Catalogo\Models\Importacion;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Support\Facades\DB;

/**
 * El administrador confirma una lista analizada y se importa en la cola
 * (HU-05.3, RF05-05). La importación hace, fila por fila, lo que dijo el
 * análisis, con las mismas acciones del panel (ImportarListaJob).
 *
 * - Queda registrada (RF05-10): quién y cuándo la confirmó, en la
 *   importación y en la bitácora.
 * - El job se encola en la misma transacción que pone «importando», como el
 *   análisis.
 * - Una importación que se detuvo (el worker se cayó, un error del sistema)
 *   se reanuda confirmándola otra vez: sigue con las filas que faltan, sin
 *   repetir las hechas.
 */
final class ConfirmarImportacion
{
    public function __construct(
        private readonly Firmante $firmante,
        private readonly Bitacora $bitacora,
        private readonly DrogueriaActual $drogueria,
    ) {}

    /** @throws ListaRechazada */
    public function handle(int $importacionId, int $userId): Importacion
    {
        $this->firmante->exigir($userId, 'Solo el administrador importa listas de productos.', 'productos.crear', 'precios.editar');

        return DB::transaction(function () use ($importacionId, $userId): Importacion {
            $importacion = Importacion::query()->lockForUpdate()->find($importacionId);
            $reanudar = $importacion !== null && $importacion->estado === EstadoImportacion::Importando
                && ($importacion->error_importacion !== null || $importacion->importacionDetenida());
            if ($importacion === null || ! ($importacion->estado === EstadoImportacion::Analizada || $reanudar)) {
                throw ListaRechazada::archivo(match ($importacion?->estado) {
                    EstadoImportacion::Importando => 'La lista ya se está importando.',
                    EstadoImportacion::Importada => 'Esa lista ya se importó.',
                    default => 'Esa lista no está lista para importar: analícela primero.',
                });
            }

            if (! $reanudar) {
                $importacion->forceFill(['estado' => EstadoImportacion::Importando, 'confirmado_at' => now()]);
            }
            // Quien la reanuda firma lo que falta: quien la confirmó puede ya no poder (la bitácora guarda a los dos).
            $importacion->forceFill(['confirmado_por' => $userId]);
            $importacion->forceFill(['error_importacion' => null])->save();

            $this->bitacora->registrar($reanudar ? 'importacion.reanudada' : 'importacion.confirmada', $userId, 'importacion', $importacion->id, despues: [
                'archivo' => $importacion->archivo_nombre,
                'duplicados' => $importacion->duplicados,
            ]);

            ImportarListaJob::dispatch($importacion->id, $this->drogueria->id());

            return $importacion;
        });
    }
}
