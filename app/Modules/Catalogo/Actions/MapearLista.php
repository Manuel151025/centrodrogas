<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Consultas\CategoriasParaProductos;
use App\Modules\Catalogo\Consultas\ListasSubidas;
use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\CampoDeLista;
use App\Modules\Catalogo\Importacion\ColumnaDeLista;
use App\Modules\Catalogo\Importacion\VistaPreviaDeLista;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\ImportacionFila;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\DB;

/**
 * El administrador dice qué columna es qué dato y ve cómo quedarían las
 * primeras filas (HU-05.1, RF05-01 y RF05-02). El mapeo se guarda en el
 * borrador: la importación (HU-05.3) leerá exactamente lo que se vio.
 *
 * Exige el precio y algo que identifique el producto (código de barras, CUM
 * o nombre), y que ninguna columna se use para dos datos.
 */
final class MapearLista
{
    public function __construct(
        private readonly Firmante $firmante,
        private readonly ListasSubidas $listas,
        private readonly CategoriasParaProductos $categorias,
    ) {}

    /**
     * @param  array<string, int|string|null>  $mapeo  CampoDeLista::value => índice de columna; vacío si no se asigna
     *
     * @throws ListaRechazada
     */
    public function handle(int $importacionId, string $hoja, int $filaEncabezados, array $mapeo, ?int $categoriaId, int $userId): VistaPreviaDeLista
    {
        $this->firmante->exigir($userId, 'Solo el administrador importa listas de productos.', 'productos.crear', 'precios.editar');

        $importacion = $this->listas->borrador($importacionId);
        if (! in_array($hoja, $this->listas->hojas($importacion), true)) {
            throw ListaRechazada::dato('hoja', 'Elija una de las hojas del archivo.');
        }
        // La primera hoja ya se recorrió al subirla; otra, se recorre ahora.
        if ($hoja !== $importacion->hoja) {
            $this->listas->exigirQueSeLea($importacion, $hoja);
        }
        $columnas = $this->listas->columnas($importacion, $hoja, $filaEncabezados);
        $limpio = self::mapeo($mapeo, count($columnas));

        if ($categoriaId !== null && $this->categorias->buscar($categoriaId) === null) {
            throw ListaRechazada::dato('categoria', 'Elija una de las categorías de la lista.');
        }

        // Otro mapeo es otra lista: el análisis anterior ya no vale (HU-05.2). Con la importación
        // bloqueada, como al cancelar: un análisis en curso no guarda otro tramo después.
        $encabezados = array_map(fn (ColumnaDeLista $columna): string => $columna->encabezado, $columnas);
        DB::transaction(function () use ($importacion, $hoja, $filaEncabezados, $limpio, $categoriaId, $encabezados): void {
            // Dentro del bloqueo se vuelve a mirar: entre la lectura y aquí la pudo analizar o cancelar otra pestaña.
            $bloqueada = Importacion::query()->lockForUpdate()->find($importacion->id);
            if ($bloqueada === null || ! $bloqueada->estado->editable()) {
                throw ListaRechazada::archivo('La lista cambió mientras tanto (se está analizando o se canceló): recargue la página.');
            }
            ImportacionFila::query()->where('importacion_id', $importacion->id)->delete();
            $importacion->forceFill([
                'estado' => EstadoImportacion::Borrador,
                'filas_analizadas' => 0,
                'error_analisis' => null,
                'hoja' => $hoja,
                'fila_encabezados' => $filaEncabezados,
                'mapeo' => $limpio,
                'encabezados' => $encabezados,
                'categoria_id' => $categoriaId,
            ])->save();
        });

        return $this->listas->vistaPrevia($importacion);
    }

    /**
     * @param  array<string, int|string|null>  $mapeo
     * @return array<string, int>
     */
    private static function mapeo(array $mapeo, int $columnas): array
    {
        $limpio = [];
        foreach ($mapeo as $campo => $columna) {
            if ($columna === null || $columna === '') {
                continue;
            }
            $dato = CampoDeLista::tryFrom((string) $campo) ?? throw ListaRechazada::dato('mapeo', 'Hay un dato que no existe en el mapeo.');
            if (! is_numeric($columna) || (int) $columna < 0 || (int) $columna >= $columnas || (string) (int) $columna !== (string) $columna) {
                throw ListaRechazada::dato("mapeo.{$dato->value}", 'Elija una de las columnas del archivo.');
            }
            if (in_array((int) $columna, $limpio, true)) {
                throw ListaRechazada::dato("mapeo.{$dato->value}", 'Esa columna ya está asignada a otro dato.');
            }
            $limpio[$dato->value] = (int) $columna;
        }

        if (! isset($limpio[CampoDeLista::Precio->value])) {
            throw ListaRechazada::dato('mapeo.'.CampoDeLista::Precio->value, 'Diga en qué columna está el precio de venta.');
        }
        if (! isset($limpio[CampoDeLista::CodigoBarras->value]) && ! isset($limpio[CampoDeLista::Cum->value]) && ! isset($limpio[CampoDeLista::Nombre->value])) {
            throw ListaRechazada::dato('mapeo.'.CampoDeLista::Nombre->value, 'Asigne al menos el código de barras, el CUM o el nombre: sin eso no se sabe qué producto es cada fila.');
        }

        return $limpio;
    }
}
