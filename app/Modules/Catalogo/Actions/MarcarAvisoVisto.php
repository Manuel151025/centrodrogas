<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Models\AvisoInvima;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\DB;

/**
 * El regente deja constancia de que vio un aviso del INVIMA (HU-03.5). El
 * aviso no se borra: queda quién lo vio y cuándo. Verlo dos veces no cambia
 * nada. Uno de otra droguería, o que no existe, no se encuentra: null.
 */
final class MarcarAvisoVisto
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(int $avisoId, int $userId): ?AvisoInvima
    {
        $this->firmante->exigir($userId, 'Solo el regente atiende los avisos del INVIMA.', 'maestro.clasificar');

        return DB::transaction(function () use ($avisoId, $userId): ?AvisoInvima {
            $aviso = AvisoInvima::query()->lockForUpdate()->find($avisoId);
            if ($aviso === null || $aviso->visto_at !== null) {
                return $aviso;
            }

            $aviso->forceFill(['visto_por' => $userId, 'visto_at' => now()])->save();
            $this->bitacora->registrar('aviso_invima.visto', $userId, 'aviso_invima', $aviso->id, [], [
                'producto_id' => $aviso->producto_id,
                'tipo' => $aviso->tipo,
            ]);

            return $aviso;
        });
    }
}
