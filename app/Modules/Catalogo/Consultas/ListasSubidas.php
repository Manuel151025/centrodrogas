<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Enums\ResultadoDeFila;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\CampoDeLista;
use App\Modules\Catalogo\Importacion\ColumnaDeLista;
use App\Modules\Catalogo\Importacion\InterpreteDeFilas;
use App\Modules\Catalogo\Importacion\LectorDeListas;
use App\Modules\Catalogo\Importacion\PlantillaAplicada;
use App\Modules\Catalogo\Importacion\VistaPreviaDeLista;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Inventario\Contracts\ConsultaProveedores;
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
        private readonly ConsultaProveedores $proveedores,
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
            ->get(['id', 'proveedor_id', 'archivo_nombre', 'estado', 'filas_analizadas', 'updated_at']);
    }

    /**
     * La lista que hace de plantilla de un proveedor (HU-05.5): la última
     * importada en la que algo se importó. Una deshecha no cuenta (deshacerla
     * es decir que estaba mal, a menudo por el mapeo), ni una en la que todo
     * falló. No hay tabla de plantillas: así no hay dos lugares que se
     * contradigan.
     */
    public function plantillaDe(int $proveedorId): ?Importacion
    {
        return Importacion::query()
            ->where('proveedor_id', $proveedorId)
            ->where('estado', EstadoImportacion::Importada->value)
            ->whereNotNull('mapeo')->whereNotNull('encabezados')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('importacion_filas')
                ->whereColumn('importacion_filas.importacion_id', 'importaciones.id')
                ->whereIn('importacion_filas.resultado', [ResultadoDeFila::Hecho->value, ResultadoDeFila::Ignorada->value]))
            ->latest('terminado_at')->latest('id')
            ->first();
    }

    /**
     * La plantilla del proveedor puesta sobre el archivo (HU-05.5):
     * - la hoja con el mismo nombre (sin tildes ni mayúsculas), o la que eligió la persona;
     * - la fila de encabezados de la plantilla, o la que eligió la persona;
     * - cada dato en la columna con el mismo encabezado, donde esté.
     *
     * Lo que falta, lo repetido, los encabezados nuevos, los que ya no están,
     * la hoja que no apareció y la categoría que ya no se puede usar se
     * señalan; nada se adivina (ni con los sinónimos de la sugerencia). Null
     * si el proveedor no tiene plantilla. Solo lee las primeras filas de la
     * hoja: la vista previa la revisa entera (MapearLista).
     */
    public function segunPlantilla(Importacion $importacion, int $proveedorId, ?string $hojaElegida = null, ?int $filaElegida = null): ?PlantillaAplicada
    {
        $base = $this->plantillaDe($proveedorId);
        if ($base === null) {
            return null;
        }
        $proveedor = (string) $this->proveedores->nombre($proveedorId);
        $encabezadosBase = array_map('strval', $base->encabezados ?? []);
        $columnasBase = [];
        foreach ($base->mapeo ?? [] as $campo => $indice) {
            if (CampoDeLista::tryFrom((string) $campo) !== null) {
                $columnasBase[(string) $campo] = $encabezadosBase[$indice] ?? '';
            }
        }

        $hojas = $this->hojas($importacion);
        $hojaFalta = null;
        if ($hojaElegida !== null && in_array($hojaElegida, $hojas, true)) {
            $hoja = $hojaElegida;
        } else {
            $iguales = array_values(array_filter($hojas, fn (string $h): bool => InterpreteDeFilas::normalizado($h) === InterpreteDeFilas::normalizado((string) $base->hoja)));
            $hoja = $iguales[0] ?? (string) $importacion->hoja;
            if ($iguales === [] && count($hojas) > 1) {
                $hojaFalta = (string) $base->hoja;
            }
        }
        $fila = $filaElegida ?? (int) $base->fila_encabezados;

        $categoriaPerdida = null;
        $categoriaId = $base->categoria_id === null ? null : (int) $base->categoria_id;
        if ($categoriaId !== null && $this->categorias->buscar($categoriaId) === null) {
            $categoriaPerdida = (string) (Categoria::query()->whereKey($categoriaId)->value('nombre') ?? 'la de la lista anterior');
            $categoriaId = null;
        }

        try {
            $columnas = $this->columnas($importacion, $hoja, $fila);
        } catch (ListaRechazada $rechazo) {
            $faltan = array_map(fn (string $e): array => ['encabezado' => $e, 'motivo' => PlantillaAplicada::NO_ESTA], $columnasBase);

            return new PlantillaAplicada($proveedor, $hoja, $fila, [], [], $faltan, [], [], $hojaFalta, $categoriaId, $categoriaPerdida, $rechazo->getMessage());
        }

        $delArchivo = [];
        foreach ($columnas as $columna) {
            if ($columna->encabezado !== '') {
                $delArchivo[InterpreteDeFilas::normalizado($columna->encabezado)][] = $columna->indice;
            }
        }
        $mapeo = [];
        $faltan = [];
        foreach ($columnasBase as $campo => $encabezado) {
            // Un dato sin encabezado nunca se encuentra: las columnas sin encabezado no se indexan.
            $indices = $delArchivo[InterpreteDeFilas::normalizado($encabezado)] ?? [];
            if (count($indices) === 1) {
                $mapeo[$campo] = $indices[0];
            } else {
                $faltan[$campo] = ['encabezado' => $encabezado, 'motivo' => match (true) {
                    $encabezado === '' => PlantillaAplicada::SIN_ENCABEZADO,
                    $indices === [] => PlantillaAplicada::NO_ESTA,
                    default => PlantillaAplicada::REPETIDA,
                }];
            }
        }

        $conocidos = [];
        foreach ($encabezadosBase as $encabezado) {
            if ($encabezado !== '') {
                $conocidos[InterpreteDeFilas::normalizado($encabezado)] = $encabezado;
            }
        }
        $nuevas = [];
        foreach ($columnas as $columna) {
            if ($columna->encabezado !== '' && ! array_key_exists(InterpreteDeFilas::normalizado($columna->encabezado), $conocidos)) {
                $nuevas[] = $columna->encabezado;
            }
        }
        // Los que estaban y ya no están, sin repetir los que ya se señalan como datos que faltan.
        $asignados = array_map(InterpreteDeFilas::normalizado(...), array_column($faltan, 'encabezado'));
        $desaparecidas = [];
        foreach ($conocidos as $normalizado => $encabezado) {
            if (! array_key_exists($normalizado, $delArchivo) && ! in_array($normalizado, $asignados, true)) {
                $desaparecidas[] = $encabezado;
            }
        }

        return new PlantillaAplicada($proveedor, $hoja, $fila, $columnas, $mapeo, $faltan, $nuevas, $desaparecidas, $hojaFalta, $categoriaId, $categoriaPerdida, null);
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
        if ($importacion->estado->conResultado()) {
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
