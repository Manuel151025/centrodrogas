<?php

namespace App\Modules\Catalogo\Jobs;

use App\Modules\Catalogo\Consultas\ReporteDeImportacion;
use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Enums\ResultadoDeFila;
use App\Modules\Catalogo\Importacion\FilaPorFila;
use App\Modules\Catalogo\Importacion\ImportadorDeFilas;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\ImportacionFila;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Importa una lista confirmada en la cola (HU-05.3, RF05-05): fila por fila,
 * con ImportadorDeFilas, que usa las acciones del panel.
 *
 * - **Por tramos encadenados**, como el análisis: cada job importa hasta
 *   FILAS_POR_JOB filas sin resultado, o lo que alcance en `$segundos`
 *   (lejos del `timeout`), y deja el siguiente.
 * - **Cada fila es una transacción** (FilaPorFila), con la fila bloqueada:
 *   el producto, su código de barras y el resultado quedan juntos o no queda
 *   nada. Una fila con resultado no se vuelve a tocar, así que dos jobs de la
 *   misma lista a la vez (una reanudación mientras el anterior seguía) no la
 *   importan dos veces.
 * - **Un error del sistema en una fila no detiene la lista:** la fila queda
 *   «no se pudo importar» y se sigue con las demás. Solo los pasajeros
 *   detienen el job, que se reintenta y repite la fila.
 * - **Si el worker se cae** (un despliegue), el job vuelve a la cola cuando
 *   vence el `retry_after` y sigue donde iba: hasta `tries` intentos. Después,
 *   la importación queda detenida con un mensaje y se reanuda desde la
 *   pantalla (ConfirmarImportacion).
 * - **Al terminar**, una sola vez aunque dos jobs lleguen al final: queda
 *   «importada», con su hora, y la bitácora guarda el archivo, su huella y
 *   cuántas filas hicieron qué (RF05-10), en la misma transacción. Después se
 *   borra el archivo: lo importado está en `importacion_filas`. Sin datos de
 *   las filas en la bitácora: eso es el reporte.
 */
final class ImportarListaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 280;

    public const FILAS_POR_JOB = 300;

    public const SEGUNDOS_POR_JOB = 200;

    /** Cuánto importa este job antes de dejarle el resto al siguiente (las pruebas lo acortan). */
    public int $segundos = self::SEGUNDOS_POR_JOB;

    public function __construct(
        public readonly int $importacionId,
        public readonly int $drogueriaId,
    ) {}

    public function handle(DrogueriaActual $drogueria, Firmante $firmante, ImportadorDeFilas $importador, FilaPorFila $filas, Bitacora $bitacora, ReporteDeImportacion $reporte): void
    {
        $drogueria->establecer($this->drogueriaId);

        $importacion = Importacion::query()->find($this->importacionId);
        if ($importacion === null || $importacion->estado !== EstadoImportacion::Importando) {
            return;
        }
        // Quien la confirmó ya no puede (se desactivó, cambió de rol): se detiene y otro administrador la reanuda.
        try {
            $firmante->exigir((int) $importacion->confirmado_por, 'Quien confirmó la importación ya no puede importar listas.', 'productos.crear', 'precios.editar');
        } catch (AuthorizationException $negado) {
            $this->fail($negado);

            return;
        }

        $inicio = hrtime(true);
        $ids = ImportacionFila::query()->where('importacion_id', $importacion->id)->whereNull('resultado')
            ->orderBy('numero')->limit(self::FILAS_POR_JOB)->pluck('id');
        foreach ($ids as $id) {
            $filas->procesar(
                $importacion->id,
                'importar',
                $id,
                fn (ImportacionFila $fila): bool => $fila->resultado === null,
                fn (ImportacionFila $fila) => $importador->importar($fila, $importacion),
                fn (ImportacionFila $fila) => $fila->forceFill([
                    'resultado' => ResultadoDeFila::Fallo,
                    'mensaje' => 'No se pudo importar por un error del sistema. Si se repite, avise al desarrollador.',
                ])->save(),
            );
            if ((hrtime(true) - $inicio) / 1e9 > $this->segundos) {
                break;
            }
        }
        // Avanza: cada tramo toca la importación (una detenida se reconoce por no avanzar).
        $importacion->touch();

        if (ImportacionFila::query()->where('importacion_id', $importacion->id)->whereNull('resultado')->exists()) {
            self::dispatch($this->importacionId, $this->drogueriaId);

            return;
        }

        $this->terminar($importacion, $bitacora, $reporte);
    }

    public function failed(?Throwable $error): void
    {
        app(DrogueriaActual::class)->establecer($this->drogueriaId);
        Importacion::query()->whereKey($this->importacionId)->where('estado', EstadoImportacion::Importando->value)
            ->update(['error_importacion' => $error instanceof AuthorizationException
                ? 'La importación se detuvo: quien la confirmó ya no puede importar listas. Otro administrador puede reanudarla.'
                : 'La importación se detuvo por un error del sistema. Puede reanudarla: sigue donde iba, sin repetir filas. Si vuelve a pasar, avise al desarrollador.', 'updated_at' => now()]);
        // La clase y el código, no el mensaje: si fue un error de SQL, el mensaje lleva los valores.
        Log::error('La importación de una lista de productos se detuvo.', [
            'importacion_id' => $this->importacionId,
            'error' => $error === null ? null : $error::class,
            'codigo' => $error?->getCode(),
        ]);
    }

    private function terminar(Importacion $importacion, Bitacora $bitacora, ReporteDeImportacion $reporte): void
    {
        $ruta = $importacion->archivo_ruta;

        $terminada = DB::transaction(function () use ($importacion, $bitacora, $reporte): bool {
            // Solo una vez, aunque dos jobs lleguen al final a la vez.
            $cambiadas = Importacion::query()->whereKey($importacion->id)->where('estado', EstadoImportacion::Importando->value)
                ->update(['estado' => EstadoImportacion::Importada->value, 'terminado_at' => now(), 'archivo_ruta' => null, 'updated_at' => now()]);
            if ($cambiadas === 0) {
                return false;
            }

            $resumen = $reporte->resumen($importacion->id);
            $bitacora->registrar('importacion.terminada', $importacion->confirmado_por, 'importacion', $importacion->id, despues: [
                'archivo' => $importacion->archivo_nombre,
                'huella' => $importacion->archivo_huella,
                'proveedor_id' => $importacion->proveedor_id,
                'filas' => (int) $importacion->filas_analizadas,
                ...$resumen['porResultado'],
                'creados' => $resumen['creados'],
                'activados' => $resumen['activados'],
                'precios_cambiados' => $resumen['preciosCambiados'],
            ]);

            return true;
        });

        if ($terminada && $ruta !== null) {
            Storage::disk('local')->delete($ruta);
        }
    }
}
