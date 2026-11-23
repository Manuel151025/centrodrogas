<?php

namespace App\Modules\Catalogo\Importacion;

use App\Modules\Catalogo\Exceptions\ListaRechazada;
use finfo;
use ZipArchive;

/**
 * Lo que se revisa de un archivo antes de leerlo (HU-05.1, riesgo S3-4).
 *
 * - **El tipo real**, por su contenido (`finfo`), no por la extensión ni por lo
 *   que dice el navegador.
 * - **Un .xlsx es un zip:** antes de abrirlo se miran las entradas sin
 *   descomprimir nada. Un zip que se infla (zip bomba) se rechaza por el total
 *   descomprimido, por el tamaño de las cadenas compartidas (el lector las lee
 *   todas cada vez que abre el libro) y por la razón de compresión; uno con
 *   demasiadas entradas, cifrado o sin las partes de un libro de Excel,
 *   también.
 * - **Un CSV es texto:** un byte nulo en cualquier parte dice que no lo es
 *   (salvo el UTF-16 del «Texto Unicode» de Excel, que se convierte).
 *
 * Las entidades externas del XML no se resuelven (PHP 8 no las carga, y el
 * lector abre el XML con LIBXML_NONET), y las fórmulas no se evalúan: se lee
 * el valor que guardó Excel (LectorDeListas).
 */
final class ArchivoDeLista
{
    public const BYTES_MAXIMOS = 5 * 1024 * 1024;

    /** Descomprimido, un libro de 5 000 filas no llega a 15 MB; el margen es para formatos y estilos. */
    public const DESCOMPRIMIDO_MAXIMO = 40 * 1024 * 1024;

    /** Las cadenas de 5 000 productos ocupan uno o dos MB; el lector las lee enteras en cada apertura. */
    public const CADENAS_MAXIMAS = 15 * 1024 * 1024;

    /** El XML de una hoja se comprime unas 10 a 20 veces; una zip bomba, cientos o miles. */
    public const RAZON_MAXIMA = 200;

    public const ENTRADAS_MAXIMAS = 1000;

    private const TIPOS_XLSX = ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'];

    private const BOM_UTF8 = "\xEF\xBB\xBF";

    private const BOM_UTF16LE = "\xFF\xFE";

    private const BOM_UTF16BE = "\xFE\xFF";

    /** @throws ListaRechazada con un mensaje para la persona */
    public static function verificar(string $ruta, string $nombreOriginal): FormatoLista
    {
        $tamano = @filesize($ruta);
        if ($tamano === false || $tamano === 0) {
            throw ListaRechazada::archivo('El archivo está vacío.');
        }
        if ($tamano > self::BYTES_MAXIMOS) {
            throw ListaRechazada::archivo('El archivo pasa de 5 MB. Divídalo en partes o quite las hojas y columnas que no son de productos.');
        }

        $extension = mb_strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
        $tipo = (string) (new finfo(FILEINFO_MIME_TYPE))->file($ruta);

        return match ($extension) {
            'xlsx' => self::xlsx($ruta, $tipo),
            'csv', 'txt' => self::csv($ruta, $tipo),
            'xls' => throw ListaRechazada::archivo('El formato .xls (Excel 97-2003) no se lee. Ábralo en Excel y guárdelo como .xlsx o .csv.'),
            default => throw ListaRechazada::archivo('Suba un archivo de Excel (.xlsx) o un .csv.'),
        };
    }

    /**
     * El texto de un CSV en UTF-8, sin BOM: el lector siempre lee UTF-8 y no
     * depende de cómo convierta `iconv` en cada sistema. La codificación se
     * decide con el archivo entero, no con su principio: una «Ñ» en la última
     * fila también cuenta.
     *
     * - UTF-16 con BOM (el «Texto Unicode» de Excel): se convierte.
     * - UTF-8, con BOM o sin él: tal cual.
     * - Lo demás se lee como Windows-1252, que es como guarda Excel en
     *   español. Los pocos bytes que Windows-1252 no define quedan como «?».
     */
    public static function csvEnUtf8(string $bytes): string
    {
        if (str_starts_with($bytes, self::BOM_UTF16LE) || str_starts_with($bytes, self::BOM_UTF16BE)) {
            $origen = str_starts_with($bytes, self::BOM_UTF16LE) ? 'UTF-16LE' : 'UTF-16BE';

            return (string) mb_convert_encoding(substr($bytes, 2), 'UTF-8', $origen);
        }
        if (str_starts_with($bytes, self::BOM_UTF8)) {
            $bytes = substr($bytes, 3);
        }

        return mb_check_encoding($bytes, 'UTF-8') ? $bytes : (string) mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
    }

    private static function xlsx(string $ruta, string $tipo): FormatoLista
    {
        if ($tipo === 'application/encrypted' || $tipo === 'application/CDFV2' || $tipo === 'application/x-ole-storage') {
            throw ListaRechazada::archivo('El archivo está protegido con contraseña o es de un formato viejo. Guárdelo sin contraseña como .xlsx.');
        }
        if (! in_array($tipo, self::TIPOS_XLSX, true)) {
            throw ListaRechazada::archivo('El archivo dice ser de Excel (.xlsx) pero no lo es.');
        }

        $zip = new ZipArchive;
        if ($zip->open($ruta, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw ListaRechazada::archivo('El archivo de Excel está dañado: no se puede abrir.');
        }

        try {
            if ($zip->numFiles > self::ENTRADAS_MAXIMAS) {
                throw ListaRechazada::archivo('El archivo de Excel tiene una estructura anormal y no se lee.');
            }

            $total = 0;
            $nombres = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entrada = $zip->statIndex($i);
                if ($entrada === false) {
                    throw ListaRechazada::archivo('El archivo de Excel está dañado: no se puede abrir.');
                }
                if (($entrada['encryption_method'] ?? 0) !== 0) {
                    throw ListaRechazada::archivo('El archivo está protegido con contraseña. Guárdelo sin contraseña como .xlsx.');
                }
                $total += $entrada['size'];
                $comprimido = max(1, $entrada['comp_size']);
                if ($total > self::DESCOMPRIMIDO_MAXIMO
                    || $entrada['size'] / $comprimido > self::RAZON_MAXIMA
                    || ($entrada['name'] === 'xl/sharedStrings.xml' && $entrada['size'] > self::CADENAS_MAXIMAS)) {
                    throw ListaRechazada::archivo('El archivo de Excel se infla demasiado al abrirlo y no se lee. Si es una lista real, expórtela como .csv.');
                }
                $nombres[$entrada['name']] = true;
            }

            if (! isset($nombres['[Content_Types].xml'], $nombres['xl/workbook.xml'])) {
                throw ListaRechazada::archivo('El archivo no es un libro de Excel (.xlsx).');
            }
        } finally {
            $zip->close();
        }

        return FormatoLista::Xlsx;
    }

    private static function csv(string $ruta, string $tipo): FormatoLista
    {
        // Ya se sabe que no pasa de 5 MB: se lee entero. finfo mira solo el principio.
        $bytes = (string) file_get_contents($ruta);
        $utf16 = str_starts_with($bytes, self::BOM_UTF16LE) || str_starts_with($bytes, self::BOM_UTF16BE);
        $texto = $utf16 ? self::csvEnUtf8($bytes) : $bytes;

        if ((! $utf16 && ! str_starts_with($tipo, 'text/')) || str_contains($texto, "\0")) {
            throw ListaRechazada::archivo('El archivo dice ser un .csv pero no es texto.');
        }

        return FormatoLista::Csv;
    }
}
