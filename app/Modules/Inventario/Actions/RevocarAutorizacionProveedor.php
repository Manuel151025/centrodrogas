<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Inventario\Exceptions\ProveedorRechazado;
use App\Modules\Inventario\Models\Proveedor;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\DB;

/**
 * El regente le quita la autorización a un proveedor, con motivo (HU-04.3a):
 * desde ese momento la recepción no lo ofrece. Lo que se autorizó y el motivo
 * quedan en la bitácora.
 */
final class RevocarAutorizacionProveedor
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(int $proveedorId, int $versionVista, string $motivo, int $userId): Proveedor
    {
        $this->firmante->exigir($userId, 'Solo el regente con registro vigente revoca la autorización de un proveedor.', 'proveedores.autorizar');

        $motivo = trim((string) preg_replace('/\s+/u', ' ', $motivo));
        if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 255) {
            throw ProveedorRechazado::dato('motivo', 'Escribe por qué se revoca, entre 5 y 255 caracteres.');
        }

        return DB::transaction(function () use ($proveedorId, $versionVista, $motivo, $userId): Proveedor {
            $proveedor = Proveedor::query()->lockForUpdate()->findOrFail($proveedorId);

            if ($proveedor->version !== $versionVista) {
                throw ProveedorRechazado::desactualizado();
            }
            if ($proveedor->autorizado_at === null) {
                throw ProveedorRechazado::dato('motivo', 'Este proveedor no está autorizado.');
            }

            $antes = ['soporte' => $proveedor->autorizacion_soporte, 'vence' => $proveedor->autorizacion_vence?->format('Y-m-d')];

            $proveedor->forceFill([
                'autorizado_at' => null,
                'autorizado_por' => null,
                'autorizacion_soporte' => null,
                'autorizacion_vence' => null,
                'version' => $proveedor->version + 1,
            ])->save();

            $this->bitacora->registrar('proveedor.autorizacion_revocada', $userId, 'proveedor', $proveedor->id, antes: $antes, despues: ['motivo' => $motivo]);

            return $proveedor->refresh();
        });
    }
}
