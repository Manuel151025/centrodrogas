<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\CampoDeLista;
use App\Modules\Catalogo\Importacion\ColumnaDeLista;
use App\Modules\Catalogo\Importacion\InterpreteDeFilas;
use App\Modules\Catalogo\Importacion\LectorDeListas;
use App\Modules\Catalogo\Importacion\VistaPreviaDeLista;
use App\Modules\Catalogo\Models\Importacion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Lo que se lee de una lista subida mientras se mapea (HU-05.1): sus hojas,
 * sus columnas con un ejemplo y la vista previa. Solo de un borrador de la
 * droguería actual (el modelo lo acota).
 */
final class ListasSubidas
{
    /** Hasta dónde se busca la fila de encabezados: una lista con más arriba es otra cosa. */
    public const FILA_ENCABEZADOS_MAXIMA = 20;

    public function __construct(
        private readonly LectorDeListas $lector,
        private readonly CategoriasParaProductos $categorias,
    ) {}

    /**
     * Las últimas listas de la droguería actual, sin las canceladas: para
     * volver a una que se está analizando o importando, o al reporte de una
     * importada (HU-05.3).
     *
     * @return Collection<int, Importacion>
     */
    public function recientes(int $cuantas = 10): Collection
    {
        return Importacion::query()->where('estado', '!=', EstadoImportacion::Cancelada->value)
            ->latest('updated_at')->latest('id')->limit($cuantas)
            ->get(['id', 'archivo_nombre', 'estado', 'filas_analizadas', 'updated_at']);
    }

    /** @throws ListaRechazada si no existe o ya no se puede mapear (se está analizando, se canceló) */
    public function borrador(int $importacionId): Importacion
    {
        $importacion = Importacion::query()->find($importacionId);
        if ($importacion === null || ! $importacion->estado->editable() || $importacion->archivo_ruta === null) {
            throw ListaRechazada::archivo('Esa lista ya no está disponible: súbala otra vez.');
        }

        return $importacion;
    }

    /**
     * Una lista para retomarla en la pantalla (la URL trae su id): de la
     * droguería actual y sin cancelar.
     */
    public function paraContinuar(int $importacionId): ?Importacion
    {
        $importacion = Importacion::query()->find($importacionId);

        if ($importacion === null) {
            return null;
        }
        // Una que se está importando o ya se importó se abre para ver su resultado (HU-05.3): ya no tiene archivo.
        if (in_array($importacion->estado, [EstadoImportacion::Importando, EstadoImportacion::Importada], true)) {
            return $importacion;
        }

        return $importacion->archivo_ruta !== null
            && ($importacion->estado->editable() || $importacion->estado === EstadoImportacion::Analizando)
            ? $importacion : null;
    }

    /** @return list<string> las que se leyeron al subirla */
    public function hojas(Importacion $importacion): array
    {
        return array_values(array_map('strval', $importacion->hojas ?? []));
    }

    /**
     * Recorre la hoja entera: que se lee y que no pasa de las 5 000 filas.
     *
     * @throws ListaRechazada
     */
    public function exigirQueSeLea(Importacion $importacion, string $hoja): void
    {
        $this->lector->contarFilasConDatos($this->ruta($importacion), $importacion->formato, $hoja);
    }

    /**
     * Las columnas de la fila de encabezados, con el primer valor que tienen
     * debajo como ejemplo.
     *
     * @return list<ColumnaDeLista>
     *
     * @throws ListaRechazada si la hoja no existe o la fila está vacía
     */
    public function columnas(Importacion $importacion, string $hoja, int $filaEncabezados): array
    {
        self::exigirFila($filaEncabezados);

        $encabezados = null;
        $ejemplos = [];
        foreach ($this->lector->filas($this->ruta($importacion), $importacion->formato, $hoja) as $numero => $celdas) {
            if ($numero < $filaEncabezados) {
                continue;
            }
            if ($numero === $filaEncabezados) {
                $encabezados = array_map(fn (string|int|float $celda): string => InterpreteDeFilas::limpio(LectorDeListas::comoTexto($celda)), $celdas);

                continue;
            }
            foreach ($celdas as $indice => $celda) {
                $texto = InterpreteDeFilas::limpio(LectorDeListas::comoTexto($celda));
                if (! isset($ejemplos[$indice]) && $texto !== '') {
                    $ejemplos[$indice] = $texto;
                }
            }
            if ($numero >= $filaEncabezados + VistaPreviaDeLista::FILAS) {
                break;
            }
        }

        if ($encabezados === null || implode('', $encabezados) === '') {
            throw ListaRechazada::dato('filaEncabezados', "La fila {$filaEncabezados} está vacía: diga en qué fila están los encabezados.");
        }

        // Una columna sin encabezado pero con datos también se puede asignar.
        $ultima = max(array_keys($encabezados + $ejemplos));
        $columnas = [];
        for ($indice = 0; $indice <= $ultima; $indice++) {
            $columnas[] = new ColumnaDeLista($indice, $encabezados[$indice] ?? '', mb_substr($ejemplos[$indice] ?? '', 0, 60));
        }

        return $columnas;
    }

    /**
     * Qué columna parece ser cada dato, por su encabezado. Es una sugerencia:
     * la persona la ve y la cambia antes de la vista previa.
     *
     * @param  list<ColumnaDeLista>  $columnas
     * @return array<string, int>
     */
    public static function sugerencia(array $columnas): array
    {
        $sugerencia = [];
        foreach (CampoDeLista::cases() as $campo) {
            foreach ($columnas as $columna) {
                if (in_array($columna->indice, $sugerencia, true)) {
                    continue;
                }
                if (in_array(InterpreteDeFilas::normalizado($columna->encabezado), $campo->sinonimos(), true)) {
                    $sugerencia[$campo->value] = $columna->indice;

                    break;
                }
            }
        }

        return $sugerencia;
    }

    /**
     * Las primeras filas con datos debajo de los encabezados, interpretadas
     * con el mapeo guardado.
     */
    public function vistaPrevia(Importacion $importacion): VistaPreviaDeLista
    {
        $interprete = $this->interprete($importacion);
        $filas = [];
        $hayMas = false;
        foreach ($this->lector->filas($this->ruta($importacion), $importacion->formato, $importacion->hoja) as $numero => $celdas) {
            if ($numero <= $importacion->fila_encabezados) {
                continue;
            }
            $fila = $interprete->interpretar($numero, $celdas);
            if ($fila === null) {
                continue;
            }
            if (count($filas) === VistaPreviaDeLista::FILAS) {
                $hayMas = true;

                break;
            }
            $filas[] = $fila;
        }

        return new VistaPreviaDeLista($filas, $hayMas);
    }

    public function interprete(Importacion $importacion): InterpreteDeFilas
    {
        $categorias = [];
        foreach ($this->categorias->todas() as $categoria) {
            $categorias[InterpreteDeFilas::normalizado($categoria->nombre)] = $categoria->id;
        }

        return new InterpreteDeFilas($importacion->mapeo ?? [], $categorias, $importacion->categoria_id);
    }

    public static function exigirFila(int $filaEncabezados): void
    {
        if ($filaEncabezados < 1 || $filaEncabezados > self::FILA_ENCABEZADOS_MAXIMA) {
            throw ListaRechazada::dato('filaEncabezados', 'Los encabezados tienen que estar entre la fila 1 y la '.self::FILA_ENCABEZADOS_MAXIMA.'.');
        }
    }

    private function ruta(Importacion $importacion): string
    {
        return Storage::disk('local')->path((string) $importacion->archivo_ruta);
    }
}
