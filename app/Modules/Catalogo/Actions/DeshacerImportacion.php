<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Jobs\DeshacerImportacionJob;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\ImportacionFila;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use App\Support\Tenancy\DrogueriaActual;
use App\Support\Trazabilidad\CorrelationId;
use Illuminate\Support\Facades\DB;

/**
 * El administrador deshace una importación entera en las 24 horas siguientes
 * (HU-05.4, RF05-11), si se equivocó de archivo o de mapeo. Lo hace la cola
 * (DeshacerImportacionJob), fila por fila, con las acciones del panel.
 *
 * - Solo una importación `importada` hace menos de 24 horas; una ya deshecha
 *   no se deshace otra vez.
 * - Queda quién y cuándo, en la importación y en la bitácora. Las acciones
 *   del job anotan cada cambio con el `correlation_id` de esta petición.
 * - El job se encola en la misma transacción que pone «deshaciendo».
 * - Una reversión detenida (error del sistema, diez minutos sin avanzar) se
 *   reanuda pidiéndola otra vez: sigue donde iba, sin repetir filas, con el
 *   mismo `correlation_id`, y firma desde ahí quien la reanuda. Reanudar no
 *   mira el plazo: termina lo que se pidió a tiempo, y lo que alguien cambió
 *   entre medio no se toca (DeshacedorDeFilas).
 * - Una importación que no dejó nada que deshacer no se ofrece.
 */
final class DeshacerImportacion
{
    public function __construct(
        private readonly Firmante $firmante,
        private readonly Bitacora $bitacora,
        private readonly DrogueriaActual $drogueria,
    ) {}

    /** @throws ListaRechazada */
    public function handle(int $importacionId, int $userId): Importacion
    {
        $this->firmante->exigir($userId, 'Solo el administrador deshace una importación.', 'productos.editar', 'precios.editar');

        return DB::transaction(function () use ($importacionId, $userId): Importacion {
            $importacion = Importacion::query()->lockForUpdate()->find($importacionId);
            $reanudar = $importacion !== null && $importacion->estado === EstadoImportacion::Deshaciendo
                && ($importacion->error_deshacer !== null || $importacion->importacionDetenida());
            if ($importacion === null || ! ($importacion->sePuedeDeshacer() || $reanudar)) {
                throw ListaRechazada::archivo(match ($importacion?->estado) {
                    EstadoImportacion::Deshaciendo => 'La importación ya se está deshaciendo.',
                    EstadoImportacion::Deshecha => 'Esa importación ya se deshizo.',
                    EstadoImportacion::Importada => 'Una importación solo se puede deshacer en las '.Importacion::PLAZO_PARA_DESHACER.' horas siguientes.',
                    EstadoImportacion::Importando => 'La lista todavía se está importando: espere a que termine.',
                    default => 'Esa lista no se ha importado.',
                });
            }
            if (! $reanudar && ! ImportacionFila::query()->where('importacion_id', $importacion->id)->paraDeshacer()->exists()) {
                throw ListaRechazada::archivo('Esa importación no dejó nada que deshacer.');
            }

            if (! $reanudar) {
                $importacion->forceFill([
                    'estado' => EstadoImportacion::Deshaciendo,
                    'deshacer_at' => now(),
                    // Todo lo que haga la reversión lleva este, también si se reanuda desde otra petición.
                    'deshacer_correlation_id' => CorrelationId::actual(),
                ]);
            }
            // Quien la reanuda firma lo que falta: quien la pidió puede ya no poder (la bitácora guarda a los dos).
            $importacion->forceFill(['deshecha_por' => $userId]);
            $importacion->forceFill(['error_deshacer' => null])->save();

            $this->bitacora->registrar($reanudar ? 'importacion.deshacer_reanudado' : 'importacion.deshacer', $userId, 'importacion', $importacion->id, despues: [
                'archivo' => $importacion->archivo_nombre,
            ]);

            DeshacerImportacionJob::dispatch($importacion->id, $this->drogueria->id());

            return $importacion;
        });
    }
}
