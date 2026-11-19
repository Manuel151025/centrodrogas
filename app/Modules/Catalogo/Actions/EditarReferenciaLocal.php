<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Data\CumYRegistro;
use App\Modules\Catalogo\Exceptions\ReferenciaLocalRechazada;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Corrige lo que cambia de una referencia local (HU-03.6; lo encontró la
 * revisión): el registro sanitario, hasta cuándo es vigente (el INVIMA lo
 * renueva; vencido, ya no se recibe) y el CUM (si no se conocía al crearla o
 * estaba mal). La importación nunca toca una local: esto es lo que la
 * mantiene al día.
 *
 * - La corrige el regente (`maestro.clasificar`), con bloqueo optimista.
 * - Las mismas reglas que al crearla: vencimiento no pasado; CUM con su
 *   formato, normalizado y sin repetir uno del maestro o de otra local.
 * - Si cambia el CUM, la propuesta de fusión que tuviera se borra: la
 *   próxima importación vuelve a buscarlo.
 * - Una local ya fusionada no se corrige: es historia.
 */
final class EditarReferenciaLocal
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(int $localId, int $versionVista, string $registroSanitario, string $venceRegistro, ?string $cumInvima, int $userId, DateTimeImmutable $hoy): CatalogoMaestro
    {
        $this->firmante->exigir($userId, 'Solo el regente con registro sanitario vigente corrige referencias del maestro.', 'maestro.clasificar');

        $registro = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $registroSanitario)));
        if (mb_strlen($registro) < 5 || mb_strlen($registro) > 50) {
            throw ReferenciaLocalRechazada::dato('registro_sanitario', 'Escriba el número de registro sanitario del INVIMA.');
        }
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $venceRegistro);
        if ($fecha === false || $fecha->format('Y-m-d') !== $venceRegistro) {
            throw ReferenciaLocalRechazada::dato('vence_registro', 'Escriba hasta cuándo es vigente el registro sanitario.');
        }
        if ($venceRegistro < $hoy->format('Y-m-d')) {
            throw ReferenciaLocalRechazada::dato('vence_registro', 'Ese registro sanitario ya venció: no se puede recibir ni vender.');
        }
        $cum = trim((string) $cumInvima);
        if ($cum !== '' && preg_match('/^\d{1,12}-\d{1,3}$/', $cum) !== 1) {
            throw ReferenciaLocalRechazada::dato('cum_invima', 'El CUM se escribe como expediente-consecutivo, por ejemplo 20077715-1. Si no lo conoce, déjelo vacío.');
        }
        $cum = $cum === '' ? null : CumYRegistro::cum($cum);

        return DB::transaction(function () use ($localId, $versionVista, $registro, $venceRegistro, $cum, $userId): CatalogoMaestro {
            // El global scope ya deja solo las locales de esta droguería, sin las fusionadas.
            $local = CatalogoMaestro::query()->where('origen', CatalogoMaestro::ORIGEN_LOCAL)->lockForUpdate()->findOrFail($localId);
            if ($local->version !== $versionVista) {
                throw ReferenciaLocalRechazada::dato('registro_sanitario', 'Otra persona cambió esta referencia mientras usted la editaba. Vuelva a abrirla.');
            }
            if ($cum !== null && $cum !== $local->cum_invima) {
                $mismoCum = CatalogoMaestro::query()->whereKeyNot($local->id)->where(fn ($q) => $q->where('cum', $cum)->orWhere('cum_invima', $cum))->first();
                if ($mismoCum !== null) {
                    throw ReferenciaLocalRechazada::yaEstaEnElMaestro('cum_invima', $mismoCum->nombre_comercial);
                }
            }

            $antes = ['registro_sanitario' => $local->registro_sanitario, 'vence_registro' => $local->vence_registro?->format('Y-m-d'), 'cum_invima' => $local->cum_invima];
            $despues = ['registro_sanitario' => $registro, 'vence_registro' => $venceRegistro, 'cum_invima' => $cum];
            if ($antes === $despues) {
                return $local;
            }

            $local->forceFill([
                'registro_sanitario' => $registro,
                'vence_registro' => $venceRegistro,
                'cum_invima' => $cum,
                // Otro CUM: la propuesta vieja ya no vale; la próxima importación busca el nuevo.
                'fusion_propuesta_con' => $cum === $local->cum_invima ? $local->fusion_propuesta_con : null,
                'version' => $local->version + 1,
            ])->save();

            $this->bitacora->registrar('catalogo_maestro.local_corregida', $userId, 'catalogo_maestro', $local->id, $antes, $despues);

            return $local;
        });
    }
}
