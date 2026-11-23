<?php

namespace App\Modules\Catalogo\Tests;

use App\Modules\Catalogo\Importacion\ColumnaDeLista;
use ZipArchive;

/**
 * Archivos de lista para las pruebas de M05, escritos a mano para controlar
 * lo que traen: textos, números, fórmulas con el valor que guardó Excel,
 * celdas vacías con formato y varias hojas.
 */
final class ListasDePrueba
{
    /**
     * Un .xlsx mínimo.
     *
     * Cada celda: un texto, un número, `['f' => fórmula, 'v' => valor guardado]`,
     * o null (una celda vacía con formato, como deja un borde en Excel).
     *
     * @param  array<string, array<int, array<int, string|int|float|array{f: string, v: string}|null>>>  $hojas  nombre => (número de fila => celdas)
     * @param  array<string, string>  $extra  entradas adicionales del zip (nombre => contenido)
     */
    public static function xlsx(array $hojas, array $extra = []): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'lista').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $overrides = '';
        $sheets = '';
        $rels = '';
        $n = 0;
        foreach ($hojas as $nombre => $filas) {
            $n++;
            $overrides .= "<Override PartName=\"/xl/worksheets/sheet{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $sheets .= '<sheet name="'.htmlspecialchars($nombre)."\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
            $rels .= "<Relationship Id=\"rId{$n}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
            $zip->addFromString("xl/worksheets/sheet{$n}.xml", self::hoja($filas));
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'.$overrides.'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$sheets.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
        foreach ($extra as $entrada => $contenido) {
            $zip->addFromString($entrada, $contenido);
        }
        $zip->close();

        return $ruta;
    }

    /** @param array<int, array<int, string|int|float|array{f: string, v: string}|null>> $filas */
    public static function hoja(array $filas, string $antes = ''): string
    {
        $xml = '';
        foreach ($filas as $numero => $celdas) {
            $xml .= "<row r=\"{$numero}\">";
            foreach ($celdas as $indice => $valor) {
                $ref = ColumnaDeLista::letraDe($indice).$numero;
                $xml .= match (true) {
                    $valor === null => "<c r=\"{$ref}\" s=\"1\"/>",
                    is_array($valor) => "<c r=\"{$ref}\" t=\"str\"><f>".htmlspecialchars($valor['f']).'</f><v>'.htmlspecialchars($valor['v']).'</v></c>',
                    is_int($valor), is_float($valor) => "<c r=\"{$ref}\"><v>{$valor}</v></c>",
                    default => "<c r=\"{$ref}\" t=\"inlineStr\"><is><t>".htmlspecialchars($valor).'</t></is></c>',
                };
            }
            $xml .= '</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'.$antes.'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>';
    }

    public static function csv(string $contenido): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'lista').'.csv';
        file_put_contents($ruta, $contenido);

        return $ruta;
    }

    /**
     * Texto que se comprime unas 40 veces: lejos de la razón de una zip bomba,
     * para probar los topes de tamaño por separado. Un bloque de 1 MB que se
     * repite: deflate solo mira 32 KB hacia atrás, así que no lo aprovecha.
     */
    public static function textoPocoRepetido(int $megas): string
    {
        mt_srand(7);
        $bloque = '';
        while (strlen($bloque) < 1024 * 1024) {
            $bloque .= chr(mt_rand(97, 122)).str_repeat('x', 60);
        }

        return str_repeat(substr($bloque, 0, 1024 * 1024), $megas);
    }
}
