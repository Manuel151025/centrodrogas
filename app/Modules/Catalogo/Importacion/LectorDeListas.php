<?php

namespace App\Modules\Catalogo\Importacion;

use App\Modules\Catalogo\Exceptions\ListaRechazada;
use DateInterval;
use DateTimeInterface;
use ErrorException;
use Generator;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\CSV\Options as OpcionesCsv;
use OpenSpout\Reader\CSV\Reader as ReaderCsv;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\XLSX\Options as OpcionesXlsx;
use OpenSpout\Reader\XLSX\Reader as ReaderXlsx;

/**
 * Lee una lista de productos fila por fila, sin cargarla entera en memoria
 * (OpenSpout) (HU-05.1).
 *
 * - **Las fórmulas no se evalúan:** de una celda con fórmula se toma el valor
 *   que guardó Excel; nunca la fórmula (`=…`) ni su resultado calculado aquí.
 * - **El tipo de la celda se conserva:** un número de Excel llega como número
 *   (int o float) y un texto como texto. Así un precio calculado (950,125) no
 *   pasa por la regla colombiana del punto de miles, que es para lo escrito.
 * - **Los números de fila son los de Excel:** las filas vacías se conservan,
 *   para que el reporte de errores diga «fila 12» y en Excel sea la 12.
 * - **Los topes cuentan lo que tiene datos:** una lista de 300 productos con
 *   bordes hasta la fila 10 000 no es una lista de 10 000; las columnas vacías
 *   del final se quitan.
 * - **Un archivo dañado es un error para la persona**, nunca un error 500,
 *   lo lance OpenSpout o PHP (una advertencia de XMLReader o de zlib, que
 *   Laravel convierte en ErrorException). Un error de programación no se
 *   disfraza de archivo dañado.
 * - **Un CSV** se lee en UTF-8 (SubirLista lo convierte al guardarlo) y con
 *   el separador que más se repite en sus primeras líneas.
 */
final class LectorDeListas
{
    /** Filas de datos de una lista. */
    public const DATOS_MAXIMOS = 5000;

    /** Filas con algo escrito: los datos, los encabezados y lo que haya encima (un título). */
    public const FILAS_CON_DATOS_MAXIMAS = self::DATOS_MAXIMOS + 20;

    /** Un tope a las filas recorridas, vacías incluidas: el tamaño ya está acotado, esto acota el tiempo. */
    public const FILAS_FISICAS_MAXIMAS = 200_000;

    public const COLUMNAS_MAXIMAS = 100;

    /** El nombre de la única «hoja» de un CSV. */
    public const HOJA_CSV = 'CSV';

    /** Excel no deja nombres de hoja de más de 31 caracteres; uno mucho más largo no es de Excel. */
    public const LARGO_HOJA = 100;

    /**
     * @return list<string>
     *
     * @throws ListaRechazada
     */
    public function hojas(string $ruta, FormatoLista $formato): array
    {
        if ($formato === FormatoLista::Csv) {
            return [self::HOJA_CSV];
        }

        $lector = $this->abrir($ruta, $formato);
        try {
            $hojas = [];
            foreach ($lector->getSheetIterator() as $hoja) {
                $nombre = $hoja->getName();
                if (mb_strlen($nombre) > self::LARGO_HOJA) {
                    throw ListaRechazada::archivo('El archivo tiene una hoja con un nombre anormalmente largo y no se lee.');
                }
                $hojas[] = $nombre;
            }

            return $hojas;
        } catch (ListaRechazada $rechazo) {
            throw $rechazo;
        } catch (OpenSpoutException|ErrorException) {
            throw self::danado();
        } finally {
            $lector->close();
        }
    }

    /**
     * Las filas de una hoja, desde la primera, con su número de Excel. Cada
     * celda es texto (sin espacios a los lados), un int o un float.
     *
     * @return Generator<int, list<string|int|float>>
     *
     * @throws ListaRechazada si la hoja no existe, el archivo está dañado o pasa de los topes
     */
    public function filas(string $ruta, FormatoLista $formato, ?string $hoja = null): Generator
    {
        $lector = $this->abrir($ruta, $formato);

        try {
            $encontrada = false;
            foreach ($lector->getSheetIterator() as $actual) {
                if ($formato === FormatoLista::Xlsx && $hoja !== null && $actual->getName() !== $hoja) {
                    continue;
                }
                $encontrada = true;
                $numero = 0;
                $conDatos = 0;
                foreach ($actual->getRowIterator() as $fila) {
                    if (++$numero > self::FILAS_FISICAS_MAXIMAS) {
                        throw self::demasiadas();
                    }
                    $celdas = self::celdas($fila->cells, $fila->getNumCells());
                    if ($celdas !== [] && ++$conDatos > self::FILAS_CON_DATOS_MAXIMAS) {
                        throw self::demasiadas();
                    }
                    yield $numero => $celdas;
                }
                break;
            }
            if (! $encontrada) {
                throw ListaRechazada::dato('hoja', "El archivo no tiene una hoja llamada «{$hoja}».");
            }
        } catch (ListaRechazada $rechazo) {
            throw $rechazo;
        } catch (OpenSpoutException|ErrorException) {
            throw self::danado();
        } finally {
            $lector->close();
        }
    }

    /**
     * Recorre la hoja entera para saber que se lee y que no pasa de los
     * topes. Devuelve cuántas filas tienen algo escrito.
     *
     * @throws ListaRechazada
     */
    public function contarFilasConDatos(string $ruta, FormatoLista $formato, ?string $hoja = null): int
    {
        $total = 0;
        foreach ($this->filas($ruta, $formato, $hoja) as $celdas) {
            if ($celdas !== []) {
                $total++;
            }
        }

        return $total;
    }

    /** Una celda, o cualquier valor que salga del lector, como lo vería la persona. */
    public static function comoTexto(string|int|float $valor): string
    {
        return is_float($valor) ? (is_finite($valor) ? (string) $valor : '') : (string) $valor;
    }

    /**
     * @param  array<int, Cell>  $celdas  con huecos donde Excel no guardó nada
     * @return list<string|int|float> sin las vacías del final
     */
    private static function celdas(array $celdas, int $total): array
    {
        $valores = [];
        for ($indice = 0; $indice < $total; $indice++) {
            $valores[] = isset($celdas[$indice]) ? self::valor($celdas[$indice]) : '';
        }
        while ($valores !== [] && end($valores) === '') {
            array_pop($valores);
        }
        if (count($valores) > self::COLUMNAS_MAXIMAS) {
            throw ListaRechazada::archivo('La lista tiene datos en más de '.self::COLUMNAS_MAXIMAS.' columnas. Deje solo las de productos.');
        }

        return $valores;
    }

    private static function valor(Cell $celda): string|int|float
    {
        $valor = $celda instanceof FormulaCell ? $celda->getComputedValue() : $celda->getValue();

        return match (true) {
            is_int($valor) => $valor,
            is_float($valor) => is_finite($valor) ? $valor : '',
            is_string($valor) => trim($valor),
            is_bool($valor) => $valor ? '1' : '0',
            $valor instanceof DateTimeInterface => $valor->format('Y-m-d'),
            $valor instanceof DateInterval, $valor === null => '',
            default => '',
        };
    }

    private function abrir(string $ruta, FormatoLista $formato): ReaderInterface
    {
        try {
            $lector = $formato === FormatoLista::Xlsx
                ? new ReaderXlsx(new OpcionesXlsx(SHOULD_PRESERVE_EMPTY_ROWS: true))
                : new ReaderCsv(new OpcionesCsv(SHOULD_PRESERVE_EMPTY_ROWS: true, FIELD_DELIMITER: self::separador($ruta)));
            $lector->open($ruta);
        } catch (OpenSpoutException|ErrorException) {
            throw self::danado();
        }

        return $lector;
    }

    /**
     * El separador de un CSV: de «;», «,» y tabulador, el que aparece en más
     * de sus primeras líneas, sin contar lo que va entre comillas. Una línea
     * de título arriba («Droguería Centro, Florencia;») no lo decide sola.
     */
    public static function separador(string $ruta): string
    {
        $muestra = (string) @file_get_contents($ruta, false, null, 0, 64 * 1024);
        $lineas = array_slice(array_filter(explode("\n", $muestra), fn (string $linea): bool => trim($linea) !== ''), 0, 30);

        $candidatos = [';' => [0, 0], ',' => [0, 0], "\t" => [0, 0]];
        foreach ($lineas as $linea) {
            $sinComillas = (string) preg_replace('/"[^"]*"/', '', $linea);
            foreach ($candidatos as $separador => [$lineasCon, $veces]) {
                $cuantas = substr_count($sinComillas, $separador);
                $candidatos[$separador] = [$lineasCon + ($cuantas > 0 ? 1 : 0), $veces + $cuantas];
            }
        }
        uasort($candidatos, fn (array $a, array $b): int => [$b[0], $b[1]] <=> [$a[0], $a[1]]);
        $elegido = array_key_first($candidatos);

        return $candidatos[$elegido][0] > 0 ? $elegido : ',';
    }

    private static function danado(): ListaRechazada
    {
        return ListaRechazada::archivo('El archivo está dañado o no es una lista: no se puede leer. Ábralo en Excel y guárdelo otra vez.');
    }

    private static function demasiadas(): ListaRechazada
    {
        return ListaRechazada::archivo('La lista pasa de '.number_format(self::DATOS_MAXIMOS, 0, ',', '.').' filas. Divídala en varios archivos.');
    }
}
