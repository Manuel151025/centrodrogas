<?php

namespace App\Modules\Inventario\Consultas;

use App\Modules\Inventario\Enums\ResultadoRecepcion;
use App\Modules\Inventario\Models\Recepcion;
use Illuminate\Support\Collection;

/** Las actas de recepción de la droguería actual, para consultarlas (HU-04.3). */
final class ActasDeRecepcion
{
    public const LIMITE = 50;

    public function una(int $recepcionId): ?Recepcion
    {
        return Recepcion::query()->with(['items', 'proveedor'])->find($recepcionId);
    }

    /**
     * Las más recientes primero, con cuántos lotes entraron y cuántos se
     * rechazaron. Las fechas, como AAAA-MM-DD; las dos incluidas.
     *
     * @return Collection<int, Recepcion>
     */
    public function recientes(?int $proveedorId = null, ?string $desde = null, ?string $hasta = null): Collection
    {
        return Recepcion::query()
            ->with('proveedor:id,nombre')
            ->withCount([
                'items as aceptados' => fn ($q) => $q->where('resultado', ResultadoRecepcion::Aceptado->value),
                'items as rechazados' => fn ($q) => $q->where('resultado', ResultadoRecepcion::Rechazado->value),
            ])
            ->when($proveedorId !== null, fn ($q) => $q->where('proveedor_id', $proveedorId))
            ->when(self::fecha($desde) !== null, fn ($q) => $q->whereDate('recibida_at', '>=', self::fecha($desde)))
            ->when(self::fecha($hasta) !== null, fn ($q) => $q->whereDate('recibida_at', '<=', self::fecha($hasta)))
            ->latest('recibida_at')->latest('id')
            ->limit(self::LIMITE)
            ->get();
    }

    /** Solo una fecha que existe; cualquier otra cosa no filtra. */
    private static function fecha(?string $texto): ?string
    {
        if ($texto === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $texto;
    }
}
