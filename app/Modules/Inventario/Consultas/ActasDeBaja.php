<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Inventario\Models\ActaBaja;

/** Las actas de baja por vencimiento, para consultarlas (HU-04.7). */
final class ActasDeBaja
{
    public function una(int $actaId): ?ActaBaja
    {
        return ActaBaja::query()
            ->with(['items' => fn ($items) => $items->orderBy('id')])
            ->find($actaId);
    }
}
