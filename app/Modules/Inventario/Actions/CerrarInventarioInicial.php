<?php

namespace App\Modules\Inventario\Actions;

use App\Modules\Identidad\Contracts\ConsultaPersonalSanitario;
use App\Modules\Inventario\Exceptions\InventarioInicialRechazado;
use App\Modules\Inventario\Models\CierreInventarioInicial;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * El regente cierra el inventario inicial de la droguería (HU-05.7, ADR-16)
 * cuando terminó de contar los estantes, antes de abrir la tienda. Es para
 * siempre: después, lo que llega entra por la recepción técnica, con su
 * proveedor y su factura, y las diferencias se corrigen con un ajuste. Así el
 * inventario inicial no queda como una puerta sin proveedor abierta para
 * siempre (Res. 1403 de 2007).
 *
 * Lo firma el regente, con su registro vigente, como las actas.
 */
final class CerrarInventarioInicial
{
    public function __construct(
        private readonly ConsultaPersonalSanitario $personal,
        private readonly Firmante $firmante,
        private readonly Bitacora $bitacora,
    ) {}

    public function handle(int $userId, DateTimeImmutable $hoy): CierreInventarioInicial
    {
        $this->firmante->exigir($userId, 'Solo el regente, con su registro sanitario vigente, cierra el inventario inicial.', 'inventario.inventario_inicial');
        $hoy = $hoy->setTimezone(new DateTimeZone((string) config('app.timezone')));

        if (CierreInventarioInicial::query()->exists()) {
            throw InventarioInicialRechazado::cabecera('cierre', 'El inventario inicial ya está cerrado.');
        }
        $registro = $this->personal->registroVigente($userId, $hoy)
            ?? throw InventarioInicialRechazado::cabecera('cierre', 'Su registro sanitario no está vigente hoy: no puede firmar el cierre.');

        try {
            return DB::transaction(function () use ($userId, $hoy, $registro): CierreInventarioInicial {
                $cierre = (new CierreInventarioInicial)->forceFill([
                    'cerrado_por' => $userId,
                    'registro_firmante' => mb_substr($registro->numeroRegistro, 0, 50),
                    'cerrado_at' => $hoy,
                ]);
                $cierre->save();
                $this->bitacora->registrar('inventario_inicial.cerrado', $userId, 'cierre_inventario_inicial', (int) $cierre->drogueria_id, despues: [
                    'registro_firmante' => $cierre->registro_firmante,
                ]);

                return $cierre;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventarioInicialRechazado::cabecera('cierre', 'El inventario inicial ya está cerrado.');
        }
    }
}
