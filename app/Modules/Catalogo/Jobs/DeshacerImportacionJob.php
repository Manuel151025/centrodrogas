<?php

namespace App\Modules\Catalogo\Jobs;

use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Enums\ResultadoDeDeshacer;
use App\Modules\Catalogo\Importacion\DeshacedorDeFilas;
use App\Modules\Catalogo\Importacion\FilaPorFila;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\ImportacionFila;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use App\Support\Tenancy\DrogueriaActual;
use App\Support\Trazabilidad\CorrelationId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Deshace una importación en la cola (HU-05.4, RF05-11), fila por fila, con
 * DeshacedorDeFilas: como ImportarListaJob, en tramos encadenados y con cada
 * fila en su transacción (FilaPorFila).
 *
 * - Solo las filas en las que la importación dejó algo (`paraDeshacer`), y
 *   solo las que no se han deshecho: deshacer se reanuda donde iba y dos
 *   jobs a la vez no deshacen una fila dos veces (criterio 4).
 * - Un error del sistema en una fila no detiene la reversión: la fila queda
 *   «no se pudo deshacer» y se sigue.
 * - Al terminar, una sola vez: «deshecha», con su hora, y la bitácora guarda
 *   cuántas filas se deshicieron y cuántas no, en la misma transacción.
 */
final class DeshacerImportacionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 280;

    public const FILAS_POR_JOB = 300;

    public const SEGUNDOS_POR_JOB = 200;

    /** Cuánto deshace este job antes de dejarle el resto al siguiente (las pruebas lo acortan). */
    public int $segundos = self::SEGUNDOS_POR_JOB;

    public function __construct(
        public readonly int $importacionId,
        public readonly int $drogueriaId,
    ) {}

    public function handle(DrogueriaActual $drogueria, Firmante $firmante, DeshacedorDeFilas $deshacedor, FilaPorFila $filas, Bitacora $bitacora): void
    {
        $drogueria->establecer($this->drogueriaId);

        $importacion = Importacion::query()->find($this->importacionId);
        if ($importacion === null || $importacion->estado !== EstadoImportacion::Deshaciendo) {
            return;
        }
        // El de la petición que la pidió: también si se reanudó desde otra (criterio 1).
        if ($importacion->deshacer_correlation_id !== null) {
            Context::add(CorrelationId::CLAVE, $importacion->deshacer_correlation_id);
        }
        // Quien la pidió ya no puede (se desactivó, cambió de rol): se detiene y otro administrador la reanuda.
        try {
            $firmante->exigir((int) $importacion->deshecha_por, 'Quien pidió deshacer la importación ya no puede hacerlo.', 'productos.editar', 'precios.editar');
        } catch (AuthorizationException $negado) {
            $this->fail($negado);

            return;
        }

        $inicio = hrtime(true);
        foreach ($this->pendientes($importacion)->limit(self::FILAS_POR_JOB)->pluck('id') as $id) {
            $filas->procesar(
                $importacion->id,
                'deshacer',
                $id,
                fn (ImportacionFila $fila): bool => $fila->deshecho === null,
                fn (ImportacionFila $fila) => $deshacedor->deshacer($fila, $importacion),
                fn (ImportacionFila $fila) => $fila->forceFill([
                    'deshecho' => ResultadoDeDeshacer::NoSePudo,
                    'mensaje_deshacer' => 'No se pudo deshacer por un error del sistema. Si se repite, avise al desarrollador.',
                ])->save(),
            );
            if ((hrtime(true) - $inicio) / 1e9 > $this->segundos) {
                break;
            }
        }
        $importacion->touch();

        if ($this->pendientes($importacion)->exists()) {
            self::dispatch($this->importacionId, $this->drogueriaId);

            return;
        }

        $this->terminar($importacion, $bitacora);
    }

    public function failed(?Throwable $error): void
    {
        app(DrogueriaActual::class)->establecer($this->drogueriaId);
        Importacion::query()->whereKey($this->importacionId)->where('estado', EstadoImportacion::Deshaciendo->value)
            ->update(['error_deshacer' => $error instanceof AuthorizationException
                ? 'Deshacer la importación se detuvo: quien lo pidió ya no puede hacerlo. Otro administrador puede reanudarlo.'
                : 'Deshacer la importación se detuvo por un error del sistema. Puede reanudarlo: sigue donde iba, sin repetir filas. Si vuelve a pasar, avise al desarrollador.', 'updated_at' => now()]);
        Log::error('Deshacer la importación de una lista de productos se detuvo.', [
            'importacion_id' => $this->importacionId,
            'error' => $error === null ? null : $error::class,
            'codigo' => $error?->getCode(),
        ]);
    }

    /** @return Builder<ImportacionFila> */
    private function pendientes(Importacion $importacion)
    {
        return ImportacionFila::query()->where('importacion_id', $importacion->id)
            ->paraDeshacer()->whereNull('deshecho')->orderBy('numero');
    }

    private function terminar(Importacion $importacion, Bitacora $bitacora): void
    {
        DB::transaction(function () use ($importacion, $bitacora): void {
            // Solo una vez, aunque dos jobs lleguen al final a la vez.
            $cambiadas = Importacion::query()->whereKey($importacion->id)->where('estado', EstadoImportacion::Deshaciendo->value)
                ->update(['estado' => EstadoImportacion::Deshecha->value, 'deshecha_at' => now(), 'updated_at' => now()]);
            if ($cambiadas === 0) {
                return;
            }

            $conteos = ImportacionFila::query()->where('importacion_id', $importacion->id)->whereNotNull('deshecho')
                ->selectRaw('deshecho, count(*) as total')->groupBy('deshecho')->pluck('total', 'deshecho');
            $bitacora->registrar('importacion.deshecha', $importacion->deshecha_por, 'importacion', $importacion->id, despues: [
                'archivo' => $importacion->archivo_nombre,
                'deshechas' => (int) ($conteos[ResultadoDeDeshacer::Deshecha->value] ?? 0),
                'no_se_pudo' => (int) ($conteos[ResultadoDeDeshacer::NoSePudo->value] ?? 0),
            ]);
        });
    }
}
