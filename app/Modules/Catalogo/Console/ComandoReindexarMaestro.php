<?php

namespace App\Modules\Catalogo\Console;

use App\Modules\Catalogo\Consultas\IndiceDePalabras;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use Illuminate\Console\Command;

/**
 * Reconstruye el índice de palabras del buscador para todo el maestro
 * (HU-03.3). Hace falta una vez en una base que ya tenía el maestro antes de
 * que existiera el buscador, o si se sospecha que el índice quedó mal. La
 * importación del INVIMA también repara lo que esté sin indexar.
 */
final class ComandoReindexarMaestro extends Command
{
    protected $signature = 'catalogo:reindexar';

    protected $description = 'Reconstruye el índice de palabras del buscador del maestro de medicamentos';

    public function handle(IndiceDePalabras $indice): int
    {
        // Todo el maestro, también las referencias locales de cada droguería (HU-03.6).
        $total = CatalogoMaestro::withoutGlobalScope('visibles')->count();
        $barra = $this->output->createProgressBar($total);

        CatalogoMaestro::withoutGlobalScope('visibles')->select('id')->chunkById(500, function ($bloque) use ($indice, $barra): void {
            $indice->reconstruir($bloque->pluck('id')->all());
            $barra->advance($bloque->count());
        });

        $barra->finish();
        $this->newLine();
        $this->info("Índice reconstruido: {$total} presentaciones.");

        return self::SUCCESS;
    }
}
