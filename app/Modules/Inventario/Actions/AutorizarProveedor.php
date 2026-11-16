<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Inventario\Exceptions\ProveedorRechazado;
use App\Modules\Inventario\Models\Proveedor;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * El regente marca que verificó que un proveedor está autorizado (HU-04.3a,
 * Res. 1403 de 2007): escribe el soporte que vio y, si lo tiene, hasta cuándo
 * vale. Solo él: `proveedores.autorizar` exige registro sanitario vigente en
 * cada uso, y el administrador no lo tiene aunque sea la misma persona.
 */
final class AutorizarProveedor
{
    public const LARGO_MINIMO_SOPORTE = 10;

    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    /** @param  string|null  $vence  como la escribe el regente (AAAA-MM-DD), o vacía */
    public function handle(int $proveedorId, int $versionVista, string $soporte, ?string $vence, int $userId, DateTimeImmutable $hoy): Proveedor
    {
        $this->firmante->exigir($userId, 'Solo el regente con registro vigente autoriza proveedores.', 'proveedores.autorizar');

        $soporte = trim((string) preg_replace('/\s+/u', ' ', $soporte));
        if (mb_strlen($soporte) < self::LARGO_MINIMO_SOPORTE || mb_strlen($soporte) > 255) {
            throw ProveedorRechazado::dato('soporte', 'Escribe qué documento verificaste (por ejemplo, «concepto sanitario favorable, acta 123 de 2026»), entre 10 y 255 caracteres.');
        }

        $vence = self::fecha($vence);

        if ($vence !== null && $vence->format('Y-m-d') < $hoy->format('Y-m-d')) {
            throw ProveedorRechazado::dato('vence', 'La fecha hasta la que vale el soporte ya pasó: con un soporte vencido no se autoriza.');
        }

        return DB::transaction(function () use ($proveedorId, $versionVista, $soporte, $vence, $userId, $hoy): Proveedor {
            $proveedor = Proveedor::query()->lockForUpdate()->findOrFail($proveedorId);

            if ($proveedor->version !== $versionVista) {
                throw ProveedorRechazado::desactualizado();
            }
            if (! $proveedor->activo) {
                throw ProveedorRechazado::inactivo();
            }

            $antes = $proveedor->autorizado_at === null ? [] : [
                'soporte' => $proveedor->autorizacion_soporte,
                'vence' => $proveedor->autorizacion_vence?->format('Y-m-d'),
            ];

            $proveedor->forceFill([
                'autorizado_at' => $hoy,
                'autorizado_por' => $userId,
                'autorizacion_soporte' => $soporte,
                'autorizacion_vence' => $vence?->format('Y-m-d'),
                'version' => $proveedor->version + 1,
            ])->save();

            $this->bitacora->registrar('proveedor.autorizado', $userId, 'proveedor', $proveedor->id, antes: $antes, despues: [
                'soporte' => $soporte,
                'vence' => $vence?->format('Y-m-d'),
            ]);

            return $proveedor->refresh();
        });
    }

    /**
     * Una fecha que existe, o ninguna. createFromFormat corre los desbordes en
     * silencio («2027-02-31» sería el 3 de marzo): una fecha que el regente no
     * escribió no vale.
     */
    private static function fecha(?string $texto): ?DateTimeImmutable
    {
        $texto = trim((string) $texto);
        if ($texto === '') {
            return null;
        }

        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $texto);
        if ($fecha === false || $fecha->format('Y-m-d') !== $texto) {
            throw ProveedorRechazado::dato('vence', 'Escribe una fecha que exista, como 2027-06-30.');
        }

        return $fecha;
    }
}
