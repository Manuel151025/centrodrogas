<?php

namespace App\Modules\Catalogo\Jobs;

use App\Modules\Catalogo\Consultas\ListasSubidas;
use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\ClasificadorDeFilas;
use App\Modules\Catalogo\Importacion\FilaClasificada;
use App\Modules\Catalogo\Importacion\LectorDeListas;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\ImportacionFila;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Analiza la lista completa en la cola (HU-05.2): interpreta cada fila
 * (HU-05.1) y decide qué haría (ClasificadorDeFilas). Lo guarda en
 * `importacion_filas` y va contando el avance para la pantalla.
 *
 * - **Por tramos encadenados:** cada job analiza hasta FILAS_POR_JOB filas y
 *   deja en la cola el siguiente, que sigue desde la última fila. Así ningún
 *   job se acerca al `timeout` (280 s, por debajo del `retry_after` de 300 s),
 *   por grande que sea el maestro o la lista. El siguiente recuerda qué
 *   productos ya trajeron las filas guardadas, para seguir reconociendo las
 *   repetidas.
 * - **Cada análisis tiene su número** (`importaciones.analisis`): un job de
 *   un análisis anterior que siga vivo no guarda nada. Cada tramo se guarda
 *   con la importación bloqueada y solo si sigue «analizando» con su número;
 *   quien la cancela o la vuelve a mapear también la bloquea.
 * - No escribe productos ni precios: eso es la importación (HU-05.3).
 * - Un archivo que no se puede leer deja la importación «fallida» con el
 *   motivo para la persona; cualquier otro error, también, sin el texto de la
 *   excepción (puede llevar el SQL con valores).
 */
final class AnalizarListaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 280;

    public const FILAS_POR_JOB = 1000;

    private const TRAMO = 200;

    public function __construct(
        public readonly int $importacionId,
        public readonly int $drogueriaId,
        public readonly int $analisis,
        public readonly int $desde = 0,
    ) {}

    public function handle(DrogueriaActual $drogueria, ListasSubidas $listas, LectorDeListas $lector, ClasificadorDeFilas $clasificador): void
    {
        $drogueria->establecer($this->drogueriaId);

        $importacion = Importacion::query()->find($this->importacionId);
        if ($importacion === null || ! $this->vigente($importacion) || $importacion->archivo_ruta === null) {
            return;
        }

        if ($this->desde === 0) {
            ImportacionFila::query()->where('importacion_id', $importacion->id)->delete();
        } else {
            $clasificador->recordar($this->clavesGuardadas($importacion));
        }
        $interprete = $listas->interprete($importacion);

        try {
            $tramo = [];
            $analizadas = 0;
            $ruta = Storage::disk('local')->path($importacion->archivo_ruta);
            foreach ($lector->filas($ruta, $importacion->formato, $importacion->hoja) as $numero => $celdas) {
                if ($numero <= max($this->desde, $importacion->fila_encabezados)) {
                    continue;
                }
                $fila = $interprete->interpretar($numero, $celdas);
                if ($fila === null) {
                    continue;
                }
                $tramo[] = $this->registro($importacion, $clasificador->clasificar($fila));
                $analizadas++;
                if (count($tramo) === self::TRAMO) {
                    if (! $this->guardar($importacion, $tramo)) {
                        return;
                    }
                    $tramo = [];
                }
                if ($analizadas === self::FILAS_POR_JOB) {
                    if ($this->guardar($importacion, $tramo)) {
                        self::dispatch($this->importacionId, $this->drogueriaId, $this->analisis, $numero);
                    }

                    return;
                }
            }
            if (! $this->guardar($importacion, $tramo)) {
                return;
            }
        } catch (ListaRechazada $rechazo) {
            $this->fallo($rechazo->getMessage());

            return;
        }

        $this->delAnalisis()->update(['estado' => EstadoImportacion::Analizada->value, 'updated_at' => now()]);
    }

    public function failed(?Throwable $error): void
    {
        app(DrogueriaActual::class)->establecer($this->drogueriaId);
        $this->fallo('El análisis no terminó por un error del sistema. Intente otra vez; si se repite, avise al desarrollador.');
        // La clase y el código, no el mensaje: si fue un error de SQL, el mensaje lleva los valores.
        Log::error('El análisis de una lista de productos falló.', [
            'importacion_id' => $this->importacionId,
            'error' => $error === null ? null : $error::class,
            'codigo' => $error?->getCode(),
        ]);
    }

    private function vigente(Importacion $importacion): bool
    {
        return $importacion->estado === EstadoImportacion::Analizando && $importacion->analisis === $this->analisis;
    }

    /** @return Builder<Importacion> la importación, solo si sigue en este análisis */
    private function delAnalisis()
    {
        return Importacion::query()->whereKey($this->importacionId)
            ->where('estado', EstadoImportacion::Analizando->value)
            ->where('analisis', $this->analisis);
    }

    /** @return array<string, int> lo que ya trajeron las filas guardadas por los tramos anteriores */
    private function clavesGuardadas(Importacion $importacion): array
    {
        $claves = [];
        foreach (ImportacionFila::query()->where('importacion_id', $importacion->id)->where('accion', '!=', 'error')
            ->orderBy('numero')->get(['numero', 'producto_id', 'catalogo_maestro_id', 'valores']) as $guardada) {
            $clave = ClasificadorDeFilas::claveDe($guardada->producto_id, $guardada->catalogo_maestro_id, $guardada->valores);
            if ($clave !== null) {
                $claves[$clave] ??= $guardada->numero;
            }
        }

        return $claves;
    }

    /** @return array<string, mixed> */
    private function registro(Importacion $importacion, FilaClasificada $clasificada): array
    {
        $fila = $clasificada->fila;
        $ahora = now();

        return [
            'drogueria_id' => $importacion->drogueria_id,
            'importacion_id' => $importacion->id,
            'numero' => $fila->numero,
            'accion' => $clasificada->accion->value,
            'valores' => json_encode($fila->valores, JSON_UNESCAPED_UNICODE),
            'originales' => json_encode($fila->originales, JSON_UNESCAPED_UNICODE),
            'errores' => $clasificada->errores === [] ? null : json_encode($clasificada->errores, JSON_UNESCAPED_UNICODE),
            'categoria_id' => $fila->categoriaId,
            'catalogo_maestro_id' => $clasificada->maestroId,
            'producto_id' => $clasificada->productoId,
            'precio_actual' => $clasificada->precioActual,
            'parecidos' => $clasificada->parecidos === [] ? null : json_encode($clasificada->parecidos, JSON_UNESCAPED_UNICODE),
            'motivo' => $clasificada->motivo,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ];
    }

    /**
     * Guarda un tramo solo si la importación sigue en este análisis, con su
     * fila bloqueada: quien la cancela o la vuelve a mapear también la
     * bloquea, así que ningún tramo llega después de que se borró el análisis.
     * Si dejó de estarlo, el análisis para. Toca `updated_at`: así se sabe que
     * avanza.
     *
     * @param  list<array<string, mixed>>  $tramo
     */
    private function guardar(Importacion $importacion, array $tramo): bool
    {
        return DB::transaction(function () use ($importacion, $tramo): bool {
            $actual = Importacion::query()->lockForUpdate()->whereKey($importacion->id)->first(['id', 'estado', 'analisis']);
            if ($actual === null || ! $this->vigente($actual)) {
                return false;
            }
            if ($tramo !== []) {
                ImportacionFila::query()->insert($tramo);
                Importacion::query()->whereKey($importacion->id)->increment('filas_analizadas', count($tramo));
            }

            return true;
        });
    }

    private function fallo(string $motivo): void
    {
        $this->delAnalisis()->update(['estado' => EstadoImportacion::Fallida->value, 'error_analisis' => mb_substr($motivo, 0, 255), 'updated_at' => now()]);
    }
}
