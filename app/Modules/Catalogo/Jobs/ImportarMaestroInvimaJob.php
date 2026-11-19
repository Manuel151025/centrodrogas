<?php

namespace App\Modules\Catalogo\Jobs;

use App\Modules\Catalogo\Actions\ImportarMaestroInvima;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Importa el maestro en la cola (HU-03.1): leer y agrupar 157.000 filas tarda
 * más de un segundo (regla 4 del CLAUDE.md).
 *
 * - Una sola importación a la vez la garantiza la acción, con un candado que
 *   también respeta `--ahora`; si hay otra en curso, este job falla y queda en
 *   `failed_jobs` con el motivo.
 * - No se reintenta sola: la acción es idempotente, así que basta con volver a
 *   lanzarla, pero un archivo malo fallaría igual cada vez.
 * - `timeout` por debajo del `retry_after` de la cola (300 s, config/queue.php):
 *   si no, la cola la daría por perdida y la marcaría fallida mientras sigue
 *   corriendo. Con el archivo real y el índice del buscador tarda unos 25 s en
 *   un computador de escritorio; en el VPS, más.
 * - La droguería va en el job porque la bitácora es de una droguería, aunque el
 *   maestro sea de todas.
 * - Si el archivo lo descargó el comando, se borra al terminar bien; uno que
 *   pasó alguien con --archivo es suyo y no se toca.
 */
final class ImportarMaestroInvimaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 280;

    public function __construct(
        public readonly string $ruta,
        public readonly int $drogueriaId,
        public readonly ?int $userId,
        public readonly bool $borrarAlTerminar = false,
    ) {}

    public function handle(DrogueriaActual $drogueria, ImportarMaestroInvima $importar): void
    {
        $drogueria->establecer($this->drogueriaId);

        $resultado = $importar->handle($this->ruta, $this->userId, function (int $procesadas, int $total): void {
            Log::info('Importación del maestro INVIMA', ['procesadas' => $procesadas, 'total' => $total]);
        });

        if ($this->borrarAlTerminar) {
            @unlink($this->ruta);
        }

        Log::info('Importación del maestro INVIMA terminada', [
            'creadas' => $resultado->creadas,
            'actualizadas' => $resultado->actualizadas,
            'sin_cambios' => $resultado->sinCambios,
            'vuelven_a_clasificar' => $resultado->vuelvenAClasificar,
            'excluidas_institucionales' => $resultado->excluidas,
            'filas_omitidas' => count($resultado->omitidas),
            'primeras_omitidas' => array_slice($resultado->omitidas, 0, 20),
            'estados_cambiados' => $resultado->estadosCambiados,
            'ausentes' => $resultado->ausentes,
            'archivo_cortado' => $resultado->archivoCortado,
        ]);
    }

    /** Corre sola cada mes (HU-03.5): si falla, que quede claro en el log. */
    public function failed(?Throwable $error): void
    {
        // La clase y el código, no el mensaje: si fue un error de SQL, el mensaje lleva los valores.
        Log::error('La importación del maestro INVIMA falló: el maestro no se actualizó este mes.', [
            'ruta' => $this->ruta,
            'error' => $error === null ? null : $error::class,
            'codigo' => $error?->getCode(),
        ]);
    }
}
