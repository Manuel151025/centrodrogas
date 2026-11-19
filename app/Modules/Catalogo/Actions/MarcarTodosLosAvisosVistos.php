<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Models\AvisoInvima;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\DB;

/**
 * El regente deja constancia de que vio todos los avisos del INVIMA que tenía
 * pendientes (HU-03.5): para cuando llegan muchos a la vez (un cambio de
 * redacción del INVIMA, por ejemplo). Solo los de su droguería, y solo hasta
 * el último que tenía en pantalla: uno que llegue mientras tanto sigue
 * pendiente. Una sola entrada en la bitácora, con cuántos fueron.
 */
final class MarcarTodosLosAvisosVistos
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(int $hastaAvisoId, int $userId): int
    {
        $this->firmante->exigir($userId, 'Solo el regente atiende los avisos del INVIMA.', 'maestro.clasificar');

        return DB::transaction(function () use ($hastaAvisoId, $userId): int {
            $marcados = AvisoInvima::query()
                ->whereNull('visto_at')
                ->whereNull('resuelto_at')
                ->where('id', '<=', $hastaAvisoId)
                ->update(['visto_por' => $userId, 'visto_at' => now()]);

            if ($marcados > 0) {
                $this->bitacora->registrar('aviso_invima.todos_vistos', $userId, 'aviso_invima', $hastaAvisoId, [], ['avisos' => $marcados]);
            }

            return $marcados;
        });
    }
}
