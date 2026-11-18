<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Models\CodigoBarras;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\DB;

/**
 * Quita un código de barras mal asociado (HU-03.4): el regente
 * (`maestro.clasificar`) o el administrador (`productos.editar`), decisión
 * del propietario. Lo que estaba asociado y quién lo había asociado quedan en
 * la bitácora. La próxima vez que se escanee, se pregunta de nuevo. Si otro
 * ya lo quitó, no hace nada.
 */
final class QuitarCodigoDeBarras
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(int $codigoId, int $userId): void
    {
        $this->firmante->exigirAlguno($userId, 'Solo el regente o el administrador quitan un código de barras.', 'maestro.clasificar', 'productos.editar');

        DB::transaction(function () use ($codigoId, $userId): void {
            $codigo = CodigoBarras::query()->lockForUpdate()->find($codigoId);
            if ($codigo === null) {
                return;
            }

            $this->bitacora->registrar('codigo_barras.quitado', $userId, 'codigo_barras', $codigo->id, antes: [
                'codigo' => $codigo->codigo,
                'catalogo_maestro_id' => $codigo->catalogo_maestro_id,
                'producto_id' => $codigo->producto_id,
                'asociado_por' => $codigo->asociado_por,
            ]);

            $codigo->delete();
        });
    }
}
