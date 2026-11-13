<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\CatalogoMaestro;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * El buscador del maestro PARA EL PERSONAL (HU-03.3, RF03-05): encontrar un
 * medicamento escribiendo su nombre comercial, su principio activo, su forma
 * o su CUM, aunque sea con errores, para activarlo o recibirlo.
 *
 * Sobre el índice de palabras (`maestro_palabras`), en tres pasos:
 *
 * 1. Para cada palabra escrita, las palabras del índice que se le parecen:
 *    iguales, que la empiezan («acetam» → ACETAMINOFEN) o a una o dos letras
 *    de distancia («losartn», «lsoartan» → LOSARTAN). Solo se comparan las que
 *    empiezan con la misma letra: un error en la primera letra no se tolera.
 *    Los números, solo iguales: 50 mg no es 500 mg.
 * 2. Las presentaciones con una palabra parecida a CADA palabra escrita. Una
 *    palabra que no está en ningún producto («caja») deja la búsqueda en cero.
 * 3. En orden de parecido; a igual parecido, primero lo que lo tiene en el
 *    nombre comercial.
 *
 * Nunca usa el código ATC ni nada que diga para qué sirve un medicamento
 * (R04). Pero OJO: el INVIMA registra nombres comerciales que dicen la
 * indicación («… CONTRA LOS SÍNTOMAS DE LA GRIPA», «NORAVER TOS»), así que
 * «gripa» encuentra esos productos por su nombre. En el panel es encontrar un
 * producto por su nombre registrado. En la tienda pública sería recomendar
 * medicamentos para un síntoma: este buscador no se reutiliza allí sin
 * resolver eso antes (doc 03 §6.4, pendiente de M06).
 */
final class BuscarEnMaestro
{
    public const LIMITE = 20;

    /** Qué tan parecida tiene que ser una palabra (1 = igual). */
    private const PARECIDO_MINIMO = 0.75;

    /** Las palabras más cortas no se comparan por parecido, solo iguales o como comienzo. */
    private const LARGO_PARA_ERRORES = 5;

    /** Cuántas presentaciones se puntúan antes de ordenar. */
    private const CANDIDATOS = 500;

    /** @return Collection<int, CatalogoMaestro> en orden de parecido */
    public function buscar(string $texto, int $limite = self::LIMITE): Collection
    {
        $texto = TextoDeBusqueda::normalizar($texto);

        // El CUM: completo, aunque traiga espacios («20048021 - 41»), o el comienzo del expediente.
        if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $texto, $cum) === 1) {
            return CatalogoMaestro::query()->where('cum', $cum[1].'-'.$cum[2])->get();
        }
        if (preg_match('/^\d{6,}$/', $texto) === 1) {
            return CatalogoMaestro::query()->where('cum', 'like', $texto.'-%')->orderBy('cum')->limit($limite)->get();
        }

        $buscadas = array_values(array_unique(array_filter(TextoDeBusqueda::palabras($texto), IndiceDePalabras::buscable(...))));

        if ($buscadas === []) {
            return new Collection;
        }

        // 1. Para cada palabra escrita, las del índice que se le parecen. Si
        // una no se parece a nada, no hay resultados: ignorarla haría que
        // «dolor de cabeza» trajera DOLORAN por «dolor» (se probó con el
        // maestro real). Mejor cero resultados y «prueba con menos palabras».
        $parecidas = [];
        foreach ($buscadas as $buscada) {
            $parecidas[$buscada] = $this->parecidasEnElIndice($buscada);
            if ($parecidas[$buscada] === []) {
                return new Collection;
            }
        }

        $ids = $this->candidatos($parecidas);
        if ($ids === []) {
            return new Collection;
        }

        // 3. En orden de parecido (el promedio, por palabra escrita, de su
        // mejor parecida en la presentación); a igual parecido, primero lo que
        // lo tiene en el nombre comercial, que es lo que se ve en la caja.
        return CatalogoMaestro::query()->whereKey($ids)->get()
            ->map(fn (CatalogoMaestro $maestro): array => [
                $maestro,
                $this->puntaje($parecidas, IndiceDePalabras::palabrasDe($maestro)),
                $this->puntaje($parecidas, TextoDeBusqueda::palabras((string) $maestro->nombre_comercial)),
                // Para desempatar: el nombre sin el relleno que a veces trae delante («-----GARMISCH»).
                ltrim(TextoDeBusqueda::normalizar((string) $maestro->nombre_comercial), ' -_.*®'),
            ])
            // Un comparador explícito: sortBy() con varias claves espera comparadores
            // de dos argumentos, y con extractores de uno ordenaba al azar.
            ->sort(fn (array $a, array $b): int => [$b[1], $b[2], $a[3]] <=> [$a[1], $a[2], $b[3]])
            ->take($limite)
            ->map(fn (array $fila): CatalogoMaestro => $fila[0])
            ->values();
    }

    /**
     * 2. Las presentaciones con una palabra parecida a cada una de las
     * escritas. Se parte de la palabra más rara («ACETAMINOFEN», no «500», que
     * está en miles) y las demás se comprueban por presentación. Si hay más
     * candidatos que el tope, primero los que la tienen en el nombre comercial.
     *
     * @param  array<string, array<string, float>>  $parecidas
     * @return list<int>
     */
    private function candidatos(array $parecidas): array
    {
        $porRareza = collect($parecidas)
            ->map(fn (array $palabras): int => DB::table('maestro_palabras')->whereIn('palabra', self::textos($palabras))->count())
            ->sort()
            ->keys();

        $consulta = DB::table('maestro_palabras as base')
            ->select('base.catalogo_maestro_id')
            ->whereIn('base.palabra', self::textos($parecidas[$porRareza->first()]))
            ->orderByDesc('base.en_nombre')
            ->orderBy('base.catalogo_maestro_id')
            ->limit(self::CANDIDATOS * 4);

        foreach ($porRareza->slice(1) as $buscada) {
            $consulta->whereExists(fn ($otra) => $otra->selectRaw('1')->from('maestro_palabras as otra')
                ->whereColumn('otra.catalogo_maestro_id', 'base.catalogo_maestro_id')
                ->whereIn('otra.palabra', self::textos($parecidas[$buscada])));
        }

        return array_slice(array_values(array_unique(array_map('intval', $consulta->pluck('catalogo_maestro_id')->all()))), 0, self::CANDIDATOS);
    }

    /**
     * Las palabras como texto. PHP convierte en entero la clave «500» de un
     * arreglo, y MySQL, al comparar la columna de texto con un número, deja el
     * índice y convierte cada fila: la búsqueda pasaba de 30 ms a casi 2 s.
     *
     * @param  array<array-key, float>  $palabras
     * @return list<string>
     */
    private static function textos(array $palabras): array
    {
        return array_map('strval', array_keys($palabras));
    }

    /** @return array<string, float> palabra del índice → parecido */
    private function parecidasEnElIndice(string $buscada): array
    {
        if (IndiceDePalabras::esNumero($buscada)) {
            return DB::table('maestro_palabras')->where('palabra', $buscada)->exists() ? [$buscada => 1.0] : [];
        }

        $vocabulario = DB::table('maestro_palabras')
            ->where('palabra', 'like', $buscada[0].'%')
            ->distinct()
            ->pluck('palabra');

        $parecidas = [];
        foreach ($vocabulario as $palabra) {
            $parecido = $this->comparar($buscada, (string) $palabra);
            if ($parecido >= self::PARECIDO_MINIMO) {
                $parecidas[(string) $palabra] = $parecido;
            }
        }

        return $parecidas;
    }

    /**
     * @param  array<string, array<string, float>>  $parecidas
     * @param  list<string>  $delMaestro
     */
    private function puntaje(array $parecidas, array $delMaestro): float
    {
        $total = 0.0;
        foreach ($parecidas as $palabras) {
            $total += max(array_map(fn (string $palabra): float => $palabras[$palabra] ?? 0.0, $delMaestro) ?: [0.0]);
        }

        return $total / count($parecidas);
    }

    private function comparar(string $buscada, string $palabra): float
    {
        if ($buscada === $palabra) {
            return 1.0;
        }

        // (Los números escritos no llegan aquí: se buscan solo iguales, en parecidasEnElIndice.)

        // Escribiendo todavía: «acetam» → ACETAMINOFEN.
        if (str_starts_with($palabra, $buscada)) {
            return 0.95;
        }

        if (strlen($buscada) < self::LARGO_PARA_ERRORES) {
            return 0.0;
        }

        return 1 - levenshtein($buscada, $palabra) / max(strlen($buscada), strlen($palabra));
    }
}
