<?php

namespace App\Modules\Catalogo\Importacion;

use App\Modules\Catalogo\Data\LecturaCumInvima;
use App\Modules\Catalogo\Exceptions\ArchivoInvimaInvalido;
use DateTimeImmutable;
use Generator;
use Throwable;

/**
 * Lee el CSV «Código Único de Medicamentos Vigentes» del INVIMA (datos.gov.co,
 * `i7cb-raxc`) y lo convierte en presentaciones listas para el maestro.
 *
 * Cómo viene el archivo (medido en noviembre de 2026, doc 01 §13.2):
 *
 * - Una fila por CUM × principio activo × rol (fabricante o importador), y las
 *   filas de un mismo CUM no vienen juntas: hay que agrupar el archivo entero.
 * - Solo interesa lo que se vende (decisiones del propietario): `estadocum =
 *   Activo`, no muestra médica, y nada que diga «uso institucional» o
 *   «prohibida su venta» (empaques de hospital o de programas del gobierno).
 * - Texto con relleno («SIN DATO» pegado en medio), fechas de relleno (años
 *   1000, 2099, 3000, 9999) y unidades escritas de muchas formas («mg.»,
 *   «æg» por µg).
 *
 * El resultado no depende del orden de las filas: lo que puede variar dentro
 * de un CUM (titular, principios, concentraciones, vías, ATC) se elige o se
 * junta en orden alfabético. Reimportar el mismo contenido reordenado no
 * cambia nada.
 *
 * Falla cerrado ante un archivo que no se parece al esperado: columnas que
 * faltan, filas cortadas o valores que el INVIMA no usa en `estadocum` o
 * `muestramedica` (un «ACTIVO» en mayúsculas importaría cero presentaciones
 * en silencio; un «SI», las muestras médicas).
 */
final class LectorCumInvima
{
    /** Por qué no entró un CUM que está en el archivo (HU-03.5). */
    public const AUSENTE_INACTIVO = 'inactivo';

    public const AUSENTE_MUESTRA_MEDICA = 'muestra_medica';

    public const AUSENTE_INSTITUCIONAL = 'institucional';

    /** Sus filas no se pudieron leer: no es un cambio del INVIMA y no se marca ausente. */
    public const DATOS_INCOMPLETOS = 'datos_incompletos';

    /** Columnas sin las cuales el archivo no es el que se espera. */
    private const COLUMNAS = [
        'expediente', 'producto', 'titular', 'registrosanitario', 'fechavencimiento', 'estadoregistro',
        'expedientecum', 'consecutivocum', 'descripcioncomercial', 'estadocum', 'muestramedica', 'atc',
        'viaadministracion', 'principioactivo', 'unidadmedida', 'cantidad', 'unidadreferencia', 'formafarmaceutica',
    ];

    /** Los únicos valores que publica el INVIMA en estas columnas. */
    private const VALORES_ESPERADOS = [
        'estadocum' => ['Activo', 'Inactivo'],
        'muestramedica' => ['Si', 'No'],
    ];

    /** Lo que no se vende en una droguería, dicho en la descripción o el nombre. */
    private const NO_VENDIBLE = '/USO\s+INSTITUCIONAL|PROHIBIDA\s+SU\s+VENTA/iu';

    /** Variantes de unidad que publica el INVIMA → forma única («æ» ya pasó a «µ»). */
    private const UNIDADES = [
        'mg.' => 'mg', 'MG' => 'mg', 'Mg' => 'mg', 'g.' => 'g', 'G' => 'g',
        'µg' => 'mcg', 'µG' => 'mcg', 'ug' => 'mcg', 'mcg.' => 'mcg',
        'U.I.' => 'UI', 'ui' => 'UI', 'IU' => 'UI', 'mL' => 'ml', 'ML' => 'ml', '-' => '',
    ];

    /** Lo que queda de una razón social cuando se quita para mostrar el laboratorio. */
    private const RAZON_SOCIAL = '/[\s,.\-]*\b(S\.?\s?A\.?\s?S|S\.?\s?A\.?\s?C\.?\s?I|S\.?\s?A|LTDA|S\.?\s?A\.?\s?E\.?\s?S\.?\s?P|E\.?\s?U|S\.?\s?C\.?\s?A|INC|CORP|GMBH|AG|S\.?\s?L)\b\.?\s*$/iu';

    /** En cuántos archivos temporales se reparten las filas para agrupar por CUM. */
    private const PARTICIONES = 16;

    /**
     * Primera pasada: valida, filtra y reparte las filas útiles en archivos
     * temporales según su CUM, de modo que todas las filas de un CUM caen en el
     * mismo. Las presentaciones se arman después, una partición a la vez, al
     * recorrer `presentaciones`: así el pico de memoria es de una partición y no
     * del archivo entero (agruparlo todo junto pasaba de 128 MB, el límite
     * habitual de un worker).
     */
    public function leer(string $ruta): LecturaCumInvima
    {
        $archivo = @fopen($ruta, 'rb');
        if ($archivo === false) {
            throw ArchivoInvimaInvalido::noSePuedeLeer($ruta);
        }

        $particiones = [];

        try {
            $encabezado = fgetcsv($archivo, escape: '');
            if ($encabezado === false) {
                throw ArchivoInvimaInvalido::vacio();
            }

            $encabezado = array_map(fn ($c) => mb_strtolower(trim((string) $c, "\u{FEFF} \t")), $encabezado);
            $faltan = array_diff(self::COLUMNAS, $encabezado);
            if ($faltan !== []) {
                throw ArchivoInvimaInvalido::faltanColumnas($faltan);
            }

            for ($i = 0; $i < self::PARTICIONES; $i++) {
                $particiones[$i] = tmpfile() ?: throw ArchivoInvimaInvalido::noSePuedeLeer('archivo temporal');
            }

            $cums = [];
            // Por qué no entró un CUM que sí está en el archivo (HU-03.5): lo que la importación marca como
            // ausente necesita su motivo, y un error de datos no es un cambio del INVIMA.
            $motivosDeAusencia = [];
            $omitidas = [];
            $excluidas = [];
            $leidas = 0;
            $linea = 1;

            while (($valores = fgetcsv($archivo, escape: '')) !== false) {
                $linea++;
                if ($valores === [null]) {
                    continue;
                }

                $leidas++;
                if (count($valores) !== count($encabezado)) {
                    $omitidas[] = ['linea' => $linea, 'motivo' => 'trae '.count($valores).' columnas y el encabezado '.count($encabezado)];

                    continue;
                }

                $fila = array_combine($encabezado, array_map('strval', $valores));

                foreach (self::VALORES_ESPERADOS as $columna => $esperados) {
                    if (! in_array($fila[$columna], $esperados, true)) {
                        throw ArchivoInvimaInvalido::valorInesperado($linea, $columna, $fila[$columna]);
                    }
                }

                $cum = $this->limpiar($fila['expedientecum']).'-'.$this->limpiar($fila['consecutivocum']);

                if ($fila['estadocum'] !== 'Activo') {
                    $motivosDeAusencia[$cum] ??= self::AUSENTE_INACTIVO;

                    continue;
                }
                if ($fila['muestramedica'] === 'Si') {
                    $motivosDeAusencia[$cum] ??= self::AUSENTE_MUESTRA_MEDICA;

                    continue;
                }

                $motivo = $this->motivoParaOmitir($fila);
                if ($motivo !== null) {
                    $omitidas[] = ['linea' => $linea, 'motivo' => $motivo];
                    // Un error de datos: el CUM sigue figurando, aunque esta vez no se pueda leer.
                    $motivosDeAusencia[$cum] = self::DATOS_INCOMPLETOS;

                    continue;
                }

                // Una presentación institucional se excluye entera, aunque lo
                // diga una sola de sus filas.
                if (preg_match(self::NO_VENDIBLE, $fila['descripcioncomercial'].' '.$fila['producto']) === 1) {
                    $excluidas[$cum] = true;

                    continue;
                }

                $cums[$cum] = true;

                $util = [$cum];
                foreach (self::COLUMNAS as $columna) {
                    $util[] = $fila[$columna];
                }
                fputcsv($particiones[crc32($cum) % self::PARTICIONES], $util, escape: '');
            }
        } catch (Throwable $error) {
            array_map('fclose', $particiones);

            throw $error;
        } finally {
            fclose($archivo);
        }

        $cums = array_diff_key($cums, $excluidas);
        foreach ($excluidas as $cum => $_) {
            $motivosDeAusencia[$cum] = self::AUSENTE_INSTITUCIONAL;
        }
        // Lo que entró no está ausente, aunque alguna de sus filas no sirviera.
        $motivosDeAusencia = array_diff_key($motivosDeAusencia, $cums);

        if ($cums === []) {
            array_map('fclose', $particiones);

            throw ArchivoInvimaInvalido::sinPresentaciones($leidas);
        }

        return new LecturaCumInvima($this->agrupar($particiones, $excluidas), count($cums), $omitidas, count($excluidas), $leidas, $motivosDeAusencia);
    }

    /**
     * Segunda pasada: arma las presentaciones de cada partición, en orden de CUM
     * dentro de ella, y cierra (borra) cada archivo temporal al terminarlo.
     *
     * @param  list<resource>  $particiones
     * @param  array<string, true>  $excluidas
     * @return Generator<string, array<string, string|null>>
     */
    private function agrupar(array $particiones, array $excluidas): Generator
    {
        try {
            foreach ($particiones as $particion) {
                rewind($particion);
                $presentaciones = $principios = $vias = $atcs = [];

                while (($valores = fgetcsv($particion, escape: '')) !== false) {
                    $cum = (string) array_shift($valores);
                    if (isset($excluidas[$cum])) {
                        continue;
                    }

                    $fila = array_combine(self::COLUMNAS, array_map('strval', $valores));
                    $presentacion = $this->presentacion($cum, $fila);

                    // El titular puede variar entre filas de un CUM: gana el primero en orden alfabético.
                    if (! isset($presentaciones[$cum]) || strcmp((string) $presentacion['titular_registro'], (string) $presentaciones[$cum]['titular_registro']) < 0) {
                        $presentaciones[$cum] = $presentacion;
                    }

                    // Un principio activo aparece una vez por rol (fabricante,
                    // importador), casi siempre con la misma concentración.
                    $principios[$cum][$this->limpiar($fila['principioactivo'])][$this->concentracion($fila)] = true;
                    $vias[$cum][$this->limpiar($fila['viaadministracion'])] = true;
                    $atcs[$cum][trim($fila['atc'])] = true;
                }

                fclose($particion);
                ksort($presentaciones, SORT_STRING);

                foreach ($presentaciones as $cum => $presentacion) {
                    $this->completar($presentacion, $principios[$cum], $vias[$cum], $atcs[$cum]);

                    yield $cum => $presentacion;
                }
            }
        } finally {
            foreach ($particiones as $particion) {
                if (is_resource($particion)) {
                    fclose($particion);
                }
            }
        }
    }

    /** @param array<string, string> $fila */
    private function motivoParaOmitir(array $fila): ?string
    {
        foreach (['expedientecum' => 'sin expediente CUM', 'consecutivocum' => 'sin consecutivo CUM', 'producto' => 'sin nombre del producto',
            'registrosanitario' => 'sin registro sanitario', 'principioactivo' => 'sin principio activo'] as $columna => $motivo) {
            if ($this->limpiar($fila[$columna]) === '') {
                return $motivo;
            }
        }

        return null;
    }

    /**
     * La presentación con los datos de una fila. Lo que se reparte entre las
     * filas del mismo CUM lo agrega completar().
     *
     * @param  array<string, string>  $fila
     * @return array<string, string|null>
     */
    private function presentacion(string $cum, array $fila): array
    {
        $titular = $this->limpiar($fila['titular']);

        return [
            'cum' => $cum,
            'registro_sanitario' => $this->limpiar($fila['registrosanitario']),
            'expediente_invima' => $this->limpiar($fila['expediente']) ?: null,
            'nombre_comercial' => mb_substr($this->limpiar($fila['producto']), 0, 255),
            'principio_activo' => '',
            'concentracion' => null,
            'forma_farmaceutica' => mb_substr($this->limpiar($fila['formafarmaceutica']), 0, 100) ?: null,
            'via_administracion' => null,
            'presentacion_comercial' => mb_substr($this->limpiar($fila['descripcioncomercial']), 0, 800) ?: null,
            'laboratorio' => $this->laboratorio($titular),
            'titular_registro' => $titular ?: null,
            'codigo_atc' => null,
            'estado_registro' => $this->limpiar($fila['estadoregistro']) ?: null,
            'vence_registro' => $this->fecha($fila['fechavencimiento']),
            'estado_cum' => 'Activo',
        ];
    }

    /**
     * Junta lo que viene repartido en varias filas, en orden alfabético para
     * que el resultado no dependa del orden del archivo.
     *
     * @param  array<string, string|null>  $presentacion
     * @param  array<string, array<string, true>>  $principios  principio activo → concentraciones
     * @param  array<string, true>  $vias
     * @param  array<string, true>  $atcs
     */
    private function completar(array &$presentacion, array $principios, array $vias, array $atcs): void
    {
        ksort($principios, SORT_STRING);

        // Si el INVIMA da dos concentraciones para el mismo principio (pasa en
        // unas 30 presentaciones), se muestran las dos: escoger una sería
        // publicar un dato que nadie verificó.
        $concentraciones = array_map(function (array $valores): string {
            $valores = array_filter(array_keys($valores), fn ($valor) => $valor !== '');
            sort($valores, SORT_STRING);

            return implode(' o ', $valores);
        }, $principios);

        $vias = array_filter(array_keys($vias), fn ($via) => $via !== '');
        sort($vias, SORT_STRING);
        $atcs = array_filter(array_keys($atcs), fn ($atc) => $atc !== '');
        sort($atcs, SORT_STRING);

        $presentacion['principio_activo'] = implode(' + ', array_keys($principios));
        // Una concentración por principio, en el mismo orden: si falta una, se dice, para no correr las demás.
        $presentacion['concentracion'] = array_filter($concentraciones) === [] ? null : implode(' + ', array_map(fn ($c) => $c ?: 'sin dato', $concentraciones));
        $presentacion['via_administracion'] = implode(', ', $vias) ?: null;
        $presentacion['codigo_atc'] = $atcs[0] ?? null;
    }

    /** @param array<string, string> $fila */
    private function concentracion(array $fila): string
    {
        $cantidad = trim($fila['cantidad']);
        if ($cantidad === '' || $cantidad === '0') {
            return '';
        }

        $unidad = str_replace('æ', 'µ', trim($fila['unidadmedida']));
        $texto = trim($cantidad.' '.(self::UNIDADES[$unidad] ?? $unidad));

        // «500 mg» por tableta se entiende solo; «50 mg» de una solución, no:
        // se agrega la referencia cuando dice una cantidad («100 ML», «AMPOLLA DE 2 ML»).
        $referencia = $this->limpiar($fila['unidadreferencia']);
        if ($referencia !== '' && (preg_match('/\d/', $referencia) === 1 || in_array(mb_strtoupper($referencia), ['ML', 'G', 'L'], true))) {
            $texto .= ' / '.$referencia;
        }

        return $texto;
    }

    /**
     * El titular sin la razón social, para mostrar como laboratorio:
     * «GENFAR S.A» y «GENFAR S.A.» quedan los dos como «Genfar». Las siglas
     * (palabras sin vocales o con números: MSD, MK, 3M) se dejan en mayúsculas.
     */
    private function laboratorio(string $titular): ?string
    {
        if ($titular === '') {
            return null;
        }

        $nombre = $titular;
        do {
            $antes = $nombre;
            $nombre = trim((string) preg_replace(self::RAZON_SOCIAL, '', $nombre), " \t,.-");
        } while ($nombre !== $antes && $nombre !== '');

        $palabras = explode(' ', $nombre !== '' ? $nombre : $titular);
        $palabras = array_map(fn (string $palabra): string => preg_match('/\d|^[^AEIOUÁÉÍÓÚaeiouáéíóú]+$/u', $palabra) === 1
            ? mb_strtoupper($palabra)
            : mb_convert_case($palabra, MB_CASE_TITLE, 'UTF-8'), $palabras);

        return mb_substr(implode(' ', $palabras), 0, 255);
    }

    /**
     * MM/DD/AAAA del INVIMA. Las fechas de relleno (años 1000, 1900, 2099,
     * 3000, 9999…) son «sin fecha»: un registro sanitario se renueva cada
     * cinco o diez años, así que nada real pasa de 2060.
     */
    private function fecha(string $valor): ?string
    {
        $fecha = DateTimeImmutable::createFromFormat('!m/d/Y', trim($valor));
        if ($fecha === false || $fecha->format('m/d/Y') !== trim($valor)) {
            return null;
        }

        $anio = (int) $fecha->format('Y');

        return $anio >= 1950 && $anio <= 2060 ? $fecha->format('Y-m-d') : null;
    }

    private function limpiar(string $texto): string
    {
        $texto = mb_scrub($texto, 'UTF-8');
        $texto = str_replace(['SIN DATO', '•'], ' ', $texto);

        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }
}
