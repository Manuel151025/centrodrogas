<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Enums\AccionDeFila;
use App\Modules\Catalogo\Enums\ResultadoDeFila;
use App\Modules\Catalogo\Models\ImportacionFila;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Lo que pasó al importar una lista (HU-05.3, RF05-05): el resumen y el
 * reporte descargable, fila por fila, con el número de la fila en el archivo
 * original y el motivo.
 *
 * El reporte es un Excel (.xlsx), no un CSV: cada celda se escribe como
 * texto (`StringCell`), así que un código de barras se ve completo, con sus
 * ceros, y nada que empiece por «=», «+», «-» o «@» se ejecuta como fórmula
 * (riesgo S3-4), sin agregarle nada al dato: el reporte corregido se puede
 * volver a subir. Primero van las filas que no se importaron.
 */
final class ReporteDeImportacion
{
    /** @var list<string> */
    private const COLUMNAS = ['Fila', 'Producto', 'Código de barras', 'CUM', 'Precio', 'Qué decía el análisis', 'Resultado', 'Motivo'];

    /** @var list<float> */
    private const ANCHOS = [8, 40, 18, 14, 12, 34, 26, 70];

    /**
     * @return array{porResultado: array<string, int>, creados: int, activados: int, preciosCambiados: int}
     */
    public function resumen(int $importacionId): array
    {
        $porResultado = array_fill_keys(array_map(fn (ResultadoDeFila $r): string => $r->value, ResultadoDeFila::cases()), 0);
        foreach (ImportacionFila::query()->where('importacion_id', $importacionId)->whereNotNull('resultado')
            ->selectRaw('resultado, count(*) as total')->groupBy('resultado')->pluck('total', 'resultado') as $resultado => $total) {
            $porResultado[$resultado] = (int) $total;
        }

        $hechas = ImportacionFila::query()->where('importacion_id', $importacionId)->where('resultado', ResultadoDeFila::Hecho->value)
            ->selectRaw('accion, count(*) as total')->groupBy('accion')->pluck('total', 'accion');

        return [
            'porResultado' => $porResultado,
            'creados' => (int) ($hechas[AccionDeFila::Crear->value] ?? 0),
            'activados' => (int) ($hechas[AccionDeFila::Activar->value] ?? 0),
            'preciosCambiados' => ImportacionFila::query()->where('importacion_id', $importacionId)
                ->where('resultado', ResultadoDeFila::Hecho->value)->whereNotNull('precio_antes')->count(),
        ];
    }

    /** Escribe el reporte en `$ruta`: primero lo que falló o quedó sin resolver, después lo demás, cada grupo por número de fila. */
    public function xlsx(int $importacionId, string $ruta): void
    {
        $opciones = new Options;
        foreach (self::ANCHOS as $columna => $ancho) {
            $opciones->setColumnWidth($ancho, $columna + 1);
        }
        $escritor = new Writer($opciones);
        $escritor->openToFile($ruta);

        try {
            $negrita = new Style(fontBold: true);
            $escritor->addRow(new Row(array_map(fn (string $titulo): StringCell => new StringCell($titulo, $negrita), self::COLUMNAS)));

            $filas = ImportacionFila::query()->where('importacion_id', $importacionId)
                ->orderByRaw('case resultado when ? then 0 when ? then 1 else 2 end', [ResultadoDeFila::Fallo->value, ResultadoDeFila::SinResolver->value])
                ->orderBy('numero');
            foreach ($filas->lazy(500) as $fila) {
                $originales = $fila->originales;
                $escritor->addRow(new Row(array_map(fn (string $valor): StringCell => new StringCell($valor), [
                    (string) $fila->numero,
                    (string) ($originales['nombre'] ?? ''),
                    (string) ($originales['codigo_barras'] ?? ''),
                    (string) ($originales['cum'] ?? ''),
                    (string) ($originales['precio'] ?? ''),
                    $fila->accion->etiqueta(),
                    $fila->resultado?->etiqueta() ?? 'No se importó',
                    (string) $fila->mensaje,
                ])));
            }
        } finally {
            $escritor->close();
        }
    }
}
