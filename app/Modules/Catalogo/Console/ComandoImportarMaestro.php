<?php

namespace App\Modules\Catalogo\Console;

use App\Modules\Catalogo\Actions\ImportarMaestroInvima;
use App\Modules\Catalogo\Exceptions\ArchivoInvimaInvalido;
use App\Modules\Catalogo\Exceptions\ImportacionEnCurso;
use App\Modules\Catalogo\Jobs\ImportarMaestroInvimaJob;
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Importa el maestro de medicamentos desde el INVIMA (HU-03.1).
 *
 * Sin --archivo, descarga el CSV oficial de datos.gov.co (decisión del
 * propietario); con --archivo, usa uno local, para cuando datos.gov.co no
 * responde. La descarga ocurre aquí, fuera de cualquier transacción (regla 6),
 * y la importación va a la cola, salvo con --ahora, que la corre en esta
 * terminal y muestra el avance.
 */
final class ComandoImportarMaestro extends Command
{
    protected $signature = 'catalogo:importar-maestro
        {--archivo= : CSV local en vez de descargarlo de datos.gov.co}
        {--nit= : NIT de la droguería en cuyo nombre queda la bitácora, si hay más de una}
        {--ahora : Importar en esta terminal, mostrando el avance, en vez de mandarlo a la cola}';

    protected $description = 'Importa el maestro de medicamentos con el CSV de CUM vigentes del INVIMA';

    public function handle(): int
    {
        $drogueria = $this->drogueria();
        if ($drogueria === null) {
            return self::FAILURE;
        }

        $descargado = ! $this->option('archivo');
        $ruta = $descargado ? $this->descargar() : (string) $this->option('archivo');
        if ($ruta === null) {
            return self::FAILURE;
        }

        if (! is_readable($ruta)) {
            $this->error("No se puede leer {$ruta}.");

            return self::FAILURE;
        }

        if (! $this->option('ahora')) {
            ImportarMaestroInvimaJob::dispatch($ruta, $drogueria->id, null, $descargado);
            $this->info('Importación en la cola. Corre php artisan queue:work si no hay un worker activo.');

            return self::SUCCESS;
        }

        app(DrogueriaActual::class)->establecer($drogueria->id);
        $barra = null;

        try {
            $resultado = app(ImportarMaestroInvima::class)->handle($ruta, null, function (int $procesadas, int $total) use (&$barra): void {
                $barra ??= tap($this->output->createProgressBar($total))->start();
                $barra->setProgress($procesadas);
            });
        } catch (ImportacionEnCurso|ArchivoInvimaInvalido $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        if ($descargado) {
            @unlink($ruta);
        }

        $barra?->finish();
        $this->newLine(2);
        $this->table(['Filas leídas', 'Presentaciones', 'Nuevas', 'Actualizadas', 'Sin cambios', 'Vuelven a clasificar', 'Cambian de estado', 'Dejan de figurar', 'Institucionales excluidas', 'Filas omitidas'], [[
            $resultado->filasLeidas, $resultado->presentaciones, $resultado->creadas, $resultado->actualizadas,
            $resultado->sinCambios, $resultado->vuelvenAClasificar, $resultado->estadosCambiados, $resultado->ausentes,
            $resultado->excluidas, count($resultado->omitidas),
        ]]);

        if ($resultado->archivoCortado) {
            $this->warn('Falta más del 10 % de lo que figuraba: el archivo parece cortado y no se marcó nada como ausente. Revise la descarga y vuelva a importar.');
        }

        foreach (array_slice($resultado->omitidas, 0, 20) as $omitida) {
            $this->line("  línea {$omitida['linea']}: {$omitida['motivo']}");
        }

        return self::SUCCESS;
    }

    private function descargar(): ?string
    {
        $url = (string) config('catalogo.invima.url_cum_vigentes');
        $directorio = storage_path('app/private/invima');
        // Nombre único y renombrado al final: una descarga a medias nunca queda
        // con el nombre de un archivo listo, ni pisa el que un job está leyendo.
        $ruta = $directorio.'/cum-vigentes-'.now()->format('Ymd-His').'-'.Str::random(6).'.csv';
        $parcial = $ruta.'.parcial';

        if (! is_dir($directorio)) {
            mkdir($directorio, 0750, true);
        }

        $this->line("Descargando {$url} …");

        try {
            Http::timeout(600)->sink($parcial)->get($url)->throw();
            rename($parcial, $ruta);
        } catch (Throwable $error) {
            @unlink($parcial);
            $this->error('No se pudo descargar el archivo del INVIMA: '.$error->getMessage());
            $this->line('Puedes descargarlo a mano desde datos.gov.co e importarlo con --archivo=ruta.csv');

            return null;
        }

        return $ruta;
    }

    private function drogueria(): ?Drogueria
    {
        $nit = $this->option('nit');
        $candidatas = Drogueria::query()
            ->where('activa', true)
            ->when($nit, fn ($consulta) => $consulta->where('nit', $nit))
            ->get();

        if ($candidatas->count() !== 1) {
            $this->error($candidatas->isEmpty()
                ? 'No hay ninguna droguería activa'.($nit ? " con NIT {$nit}" : '').': corre primero php artisan db:seed.'
                : 'Hay varias droguerías: indica cuál con --nit.');

            return null;
        }

        return $candidatas->first();
    }
}
