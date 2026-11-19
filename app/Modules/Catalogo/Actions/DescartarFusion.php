<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Exceptions\ReferenciaLocalRechazada;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\DB;

/**
 * El regente dice que la referencia del INVIMA propuesta no es la misma que
 * su local (HU-03.6): el CUM que se escribió estaba mal. Se borra ese CUM y
 * la propuesta, para que no se vuelva a proponer; la local sigue como estaba.
 * Queda en la bitácora.
 */
final class DescartarFusion
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(int $localId, int $userId): CatalogoMaestro
    {
        $this->firmante->exigir($userId, 'Solo el regente con registro sanitario vigente decide sobre las referencias del maestro.', 'maestro.clasificar');

        return DB::transaction(function () use ($localId, $userId): CatalogoMaestro {
            // El global scope del maestro ya deja solo las locales de esta droguería.
            $local = CatalogoMaestro::query()
                ->where('origen', CatalogoMaestro::ORIGEN_LOCAL)
                ->lockForUpdate()
                ->findOrFail($localId);
            if ($local->fusion_propuesta_con === null) {
                throw ReferenciaLocalRechazada::noSePuedeFusionar('Esta referencia no tiene una propuesta de fusión. Vuelva a abrir la lista.');
            }

            $antes = ['cum_invima' => $local->cum_invima, 'fusion_propuesta_con' => $local->fusion_propuesta_con];
            $local->forceFill(['cum_invima' => null, 'fusion_propuesta_con' => null, 'version' => $local->version + 1])->save();
            $this->bitacora->registrar('catalogo_maestro.fusion_descartada', $userId, 'catalogo_maestro', $local->id, $antes, ['cum_invima' => null]);

            return $local;
        });
    }
}
