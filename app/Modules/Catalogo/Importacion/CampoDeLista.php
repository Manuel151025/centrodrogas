<?php

namespace App\Modules\Catalogo\Importacion;

/**
 * A qué dato del producto corresponde una columna de la lista (HU-05.1).
 *
 * No hay campos de inventario (existencias, lote, vencimiento): la importación
 * nunca crea inventario. Eso entra por la recepción técnica o por el
 * inventario inicial, con su acta (decisión del propietario, 22-11-2026;
 * riesgo S3-3).
 */
enum CampoDeLista: string
{
    case CodigoBarras = 'codigo_barras';
    case Cum = 'cum';
    case Nombre = 'nombre';
    case Marca = 'marca';
    case Presentacion = 'presentacion';
    case Precio = 'precio';
    case Categoria = 'categoria';

    public function etiqueta(): string
    {
        return match ($this) {
            self::CodigoBarras => 'Código de barras',
            self::Cum => 'CUM',
            self::Nombre => 'Nombre',
            self::Marca => 'Marca',
            self::Presentacion => 'Presentación',
            self::Precio => 'Precio de venta',
            self::Categoria => 'Categoría',
        };
    }

    /** Lo que identifica la fila: con alguno basta para saber qué producto es. */
    public function identifica(): bool
    {
        return in_array($this, [self::CodigoBarras, self::Cum, self::Nombre], true);
    }

    /**
     * Encabezados con los que se sugiere la columna, ya sin tildes y en
     * minúsculas. Es solo una sugerencia: la persona la confirma en la vista
     * previa. Solo lo que no es ambiguo (riesgo S3-2):
     * - «Precio» a secas no sugiere el precio de venta: en la lista de un
     *   proveedor suele ser lo que cobra él, el costo de la droguería. Tampoco
     *   «Costo».
     * - «Código» y «Referencia» no sugieren nada: suelen ser el código interno.
     *
     * @return list<string>
     */
    public function sinonimos(): array
    {
        return match ($this) {
            self::CodigoBarras => ['codigo de barras', 'cod barras', 'codigo barras', 'cod. barras', 'barras', 'ean', 'ean13', 'ean 13', 'gtin', 'upc', 'barcode'],
            self::Cum => ['cum', 'codigo cum', 'cod cum', 'codigo unico de medicamento'],
            self::Nombre => ['nombre', 'descripcion', 'producto', 'nombre del producto', 'articulo', 'detalle'],
            self::Marca => ['marca', 'laboratorio', 'fabricante', 'lab'],
            self::Presentacion => ['presentacion', 'empaque', 'unidad de venta', 'contenido'],
            self::Precio => ['precio de venta', 'precio venta', 'pvp', 'precio publico', 'precio al publico', 'p. venta'],
            self::Categoria => ['categoria', 'linea', 'familia', 'grupo', 'seccion'],
        };
    }
}
