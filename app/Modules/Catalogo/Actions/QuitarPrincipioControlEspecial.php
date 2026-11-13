<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Models\PrincipioControlEspecial;
use App\Support\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;

/**
 * El regente quita un principio activo de la lista de control especial
 * (HU-03.2). La bitácora conserva cuál era y quién lo quitó.
 */
final class QuitarPrincipioControlEspecial
{
    public function __construct(private readonly Bitacora $bitacora) {}

    public function handle(int $principioId, int $userId): void
    {
        DB::transaction(function () use ($principioId, $userId): void {
            $principio = PrincipioControlEspecial::query()->lockForUpdate()->find($principioId);
            if ($principio === null) {
                return;
            }

            $this->bitacora->registrar('control_especial.principio_quitado', $userId, 'principio_control_especial', $principio->id, antes: ['nombre' => $principio->nombre]);

            $principio->delete();
        });
    }
}
