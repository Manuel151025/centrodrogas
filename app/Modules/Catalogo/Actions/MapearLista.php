<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Consultas\CategoriasParaProductos;
use App\Modules\Catalogo\Consultas\ListasSubidas;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\CampoDeLista;
use App\Modules\Catalogo\Importacion\VistaPreviaDeLista;
use App\Support\Autorizacion\Firmante;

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

        $importacion->forceFill([
            'hoja' => $hoja,
            'fila_encabezados' => $filaEncabezados,
            'mapeo' => $limpio,
            'categoria_id' => $categoriaId,
        ])->save();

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
