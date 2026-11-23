<?php

use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\ArchivoDeLista;
use App\Modules\Catalogo\Importacion\CampoDeLista;
use App\Modules\Catalogo\Importacion\ColumnaDeLista;
use App\Modules\Catalogo\Importacion\FormatoLista;
use App\Modules\Catalogo\Importacion\InterpreteDeFilas;
use App\Modules\Catalogo\Importacion\LectorDeListas;
use App\Modules\Catalogo\Importacion\PrecioDeLista;
use App\Modules\Catalogo\Tests\ListasDePrueba;

/*
 * Leer una lista de productos en Excel o CSV sin confiar en ella (HU-05.1,
 * riesgos S3-4 y S3-5): el archivo se revisa antes de abrirlo, las fórmulas
 * no se evalúan y cada celda se interpreta con las reglas del panel.
 */

/** @param array<int, array<int, mixed>> $filas */
function libro(array $filas, string $hoja = 'Productos'): string
{
    return ListasDePrueba::xlsx([$hoja => $filas]);
}

/** Todas las filas como [número => celdas]. */
function filasDe(string $ruta, FormatoLista $formato, ?string $hoja = null): array
{
    return iterator_to_array(app(LectorDeListas::class)->filas($ruta, $formato, $hoja));
}

function rechazoDe(callable $hacer): ?string
{
    try {
        $hacer();
    } catch (ListaRechazada $rechazo) {
        return $rechazo->getMessage();
    }

    return null;
}

// --- El archivo se revisa antes de abrirlo ------------------------------------

it('acepta un .xlsx y un .csv de verdad', function () {
    expect(ArchivoDeLista::verificar(libro([1 => ['Nombre', 'Precio']]), 'lista.xlsx'))->toBe(FormatoLista::Xlsx)
        ->and(ArchivoDeLista::verificar(ListasDePrueba::csv("Nombre;Precio\nPañales;45900\n"), 'lista.csv'))->toBe(FormatoLista::Csv);
});

it('rechaza el archivo vacío, el que pasa de 5 MB y el .xls viejo', function () {
    $grande = ListasDePrueba::csv(str_repeat("Pañales;45900\n", 400_000));

    expect(rechazoDe(fn () => ArchivoDeLista::verificar(ListasDePrueba::csv(''), 'lista.csv')))->toContain('vacío')
        ->and(rechazoDe(fn () => ArchivoDeLista::verificar($grande, 'lista.csv')))->toContain('5 MB')
        ->and(rechazoDe(fn () => ArchivoDeLista::verificar(ListasDePrueba::csv('x'), 'lista.xls')))->toContain('.xls')
        ->and(rechazoDe(fn () => ArchivoDeLista::verificar(ListasDePrueba::csv('x'), 'lista.pdf')))->toContain('.xlsx');
});

it('mira el contenido, no la extensión: un texto llamado .xlsx y un binario llamado .csv se rechazan', function () {
    expect(rechazoDe(fn () => ArchivoDeLista::verificar(ListasDePrueba::csv("Nombre;Precio\n"), 'lista.xlsx')))->toContain('no lo es')
        ->and(rechazoDe(fn () => ArchivoDeLista::verificar(ListasDePrueba::csv("Nombre\0;Precio\n"), 'lista.csv')))->toContain('no es texto')
        // finfo solo mira el principio: un byte nulo a los 70 KB lo encuentra la revisión propia.
        ->and(rechazoDe(fn () => ArchivoDeLista::verificar(ListasDePrueba::csv(str_repeat("Pañales;45900\n", 5000)."x\0y\n"), 'lista.csv')))->toContain('no es texto');
});

it('un archivo con contraseña o de Office viejo, llamado .xlsx, se rechaza con su motivo', function () {
    $ole = ListasDePrueba::csv("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 4096));

    expect(rechazoDe(fn () => ArchivoDeLista::verificar($ole, 'lista.xlsx')))->toContain('contraseña');
});

it('rechaza un zip que no es un libro de Excel', function () {
    $ruta = tempnam(sys_get_temp_dir(), 'zip').'.xlsx';
    $zip = new ZipArchive;
    $zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('documento.txt', 'hola');
    $zip->close();

    expect(rechazoDe(fn () => ArchivoDeLista::verificar($ruta, 'lista.xlsx')))->toContain('no es un libro de Excel');
});

it('rechaza una zip bomba sin descomprimirla: un archivo pequeño que se infla cientos de veces', function () {
    // 4 MB de ceros se comprimen a unos pocos KB: la razón pasa de mil.
    $ruta = ListasDePrueba::xlsx(['Productos' => [1 => ['Nombre']]], ['xl/media/relleno.bin' => str_repeat("\0", 4 * 1024 * 1024)]);

    expect(filesize($ruta))->toBeLessThan(ArchivoDeLista::BYTES_MAXIMOS)
        ->and(rechazoDe(fn () => ArchivoDeLista::verificar($ruta, 'lista.xlsx')))->toContain('se infla');
});

it('rechaza un libro que descomprimido pasa de 40 MB, aunque ninguna parte se infle como una bomba', function () {
    $ruta = ListasDePrueba::xlsx(['Productos' => [1 => ['Nombre']]], [
        'xl/media/a.bin' => ListasDePrueba::textoPocoRepetido(21),
        'xl/media/b.bin' => ListasDePrueba::textoPocoRepetido(21),
    ]);

    expect(filesize($ruta))->toBeLessThan(ArchivoDeLista::BYTES_MAXIMOS)
        ->and(rechazoDe(fn () => ArchivoDeLista::verificar($ruta, 'lista.xlsx')))->toContain('se infla');
});

it('rechaza unas cadenas compartidas de más de 15 MB: el lector las lee enteras cada vez que abre el libro', function () {
    $ruta = ListasDePrueba::xlsx(['Productos' => [1 => ['Nombre']]], ['xl/sharedStrings.xml' => ListasDePrueba::textoPocoRepetido(16)]);

    expect(rechazoDe(fn () => ArchivoDeLista::verificar($ruta, 'lista.xlsx')))->toContain('se infla');
});

it('rechaza un zip con más de mil entradas', function () {
    $extra = [];
    for ($i = 0; $i < ArchivoDeLista::ENTRADAS_MAXIMAS; $i++) {
        $extra["xl/media/{$i}.txt"] = 'x';
    }

    expect(rechazoDe(fn () => ArchivoDeLista::verificar(ListasDePrueba::xlsx(['Productos' => [1 => ['Nombre']]], $extra), 'lista.xlsx')))
        ->toContain('estructura anormal');
});

// --- Lectura -------------------------------------------------------------------

it('de una celda con fórmula lee el valor que guardó Excel, nunca la fórmula', function () {
    $ruta = libro([
        1 => ['Nombre', 'Precio'],
        2 => [['f' => 'HYPERLINK("http://malo.example","Pañales")', 'v' => 'Pañales'], ['f' => 'B3*2', 'v' => '45900']],
    ]);

    expect(filasDe($ruta, FormatoLista::Xlsx)[2])->toBe(['Pañales', '45900']);
});

it('no resuelve entidades externas del XML (XXE)', function () {
    $secreto = ListasDePrueba::csv('SECRETO-DEL-SERVIDOR');
    $doctype = '<!DOCTYPE worksheet [<!ENTITY robo SYSTEM "file:///'.str_replace('\\', '/', $secreto).'">]>';
    $ruta = ListasDePrueba::xlsx(['Productos' => []], ['xl/worksheets/sheet1.xml' => str_replace(
        '<sheetData></sheetData>',
        '<sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>a&robo;b</t></is></c></row></sheetData>',
        ListasDePrueba::hoja([], $doctype),
    )]);

    $leido = rescue(fn () => json_encode(filasDe($ruta, FormatoLista::Xlsx)), fn (Throwable $e) => $e::class, false);

    expect($leido)->not->toContain('SECRETO');
});

/** Un libro con el XML de la hoja dañado a `$desde` bytes de su principio (como un adjunto a medias). */
function libroDanado(int $desde): string
{
    $filas = [1 => ['Nombre', 'Precio']];
    for ($i = 2; $i < 3000; $i++) {
        $filas[$i] = ["Producto número {$i} ".md5((string) $i), $i * 100];
    }
    $ruta = libro($filas);
    $bytes = (string) file_get_contents($ruta);
    $inicio = strpos($bytes, 'xl/worksheets/sheet1.xml') + strlen('xl/worksheets/sheet1.xml') + $desde;
    file_put_contents($ruta, substr_replace($bytes, str_repeat('ÿ', 64), $inicio, 64));

    return $ruta;
}

/** Como en producción: Laravel convierte las advertencias de PHP en ErrorException (bajo PHPUnit se las queda PHPUnit). */
function comoEnProduccion(callable $hacer): mixed
{
    set_error_handler(fn (int $nivel, string $mensaje, string $archivo, int $linea) => throw new ErrorException($mensaje, 0, $nivel, $archivo, $linea));
    try {
        return $hacer();
    } finally {
        restore_error_handler();
    }
}

it('un libro dañado al principio de la hoja es un error para la persona, no un error 500', function () {
    $ruta = libroDanado(200);

    // Según dónde caiga el daño, lo detecta la revisión del zip o la lectura: nunca pasa de largo.
    expect(comoEnProduccion(fn () => rechazoDe(function () use ($ruta) {
        ArchivoDeLista::verificar($ruta, 'lista.xlsx');
        filasDe($ruta, FormatoLista::Xlsx);
    })))->toContain('dañado');
});

it('un libro dañado a mitad de la hoja también: falla al recorrerla, en la subida o en el worker', function () {
    $ruta = libroDanado(20_000);

    expect(comoEnProduccion(fn () => rechazoDe(fn () => filasDe($ruta, FormatoLista::Xlsx))))->toContain('dañado')
        ->and(comoEnProduccion(fn () => rechazoDe(fn () => app(LectorDeListas::class)->contarFilasConDatos($ruta, FormatoLista::Xlsx))))->toContain('dañado');
});

it('conserva los números de fila de Excel aunque haya filas vacías', function () {
    $filas = filasDe(libro([1 => ['Nombre'], 2 => ['Pañales'], 5 => ['Toallas']]), FormatoLista::Xlsx);

    expect($filas[2])->toBe(['Pañales'])->and($filas[3])->toBe([])->and($filas[5])->toBe(['Toallas']);
});

it('un número de Excel llega como número: entero sin decimales ni notación científica, decimal con los suyos', function () {
    $ruta = libro([1 => ['Código', 'Interno', 'Precio'], 2 => [7702123456789, 1234567890123456, 12500.5]]);

    expect(filasDe($ruta, FormatoLista::Xlsx)[2])->toBe([7702123456789, 1234567890123456, 12500.5]);
});

it('las celdas vacías con formato no cuentan: ni filas hasta la 10 000 ni columnas hasta la XFD', function () {
    $filas = [1 => ['Nombre', 'Precio', 16383 => null], 2 => ['Pañales', 45900]];
    for ($i = 3; $i <= 10_000; $i++) {
        $filas[$i] = [null];
    }
    $ruta = libro($filas);

    $leidas = filasDe($ruta, FormatoLista::Xlsx);

    expect($leidas[1])->toBe(['Nombre', 'Precio'])->and($leidas[10_000])->toBe([])
        ->and(app(LectorDeListas::class)->contarFilasConDatos($ruta, FormatoLista::Xlsx))->toBe(2);
});

it('una lista con datos en más de 100 columnas se rechaza', function () {
    $ruta = libro([1 => array_fill(0, LectorDeListas::COLUMNAS_MAXIMAS + 1, 'x')]);

    expect(rechazoDe(fn () => filasDe($ruta, FormatoLista::Xlsx)))->toContain('100 columnas');
});

it('deja de leer una lista de más de 5 000 filas con datos', function () {
    $ruta = ListasDePrueba::csv(str_repeat("Pañales;1\n", LectorDeListas::FILAS_CON_DATOS_MAXIMAS + 1));

    expect(rechazoDe(fn () => filasDe($ruta, FormatoLista::Csv)))->toContain('5.000 filas');
});

it('lee la hoja que se elige de un libro con varias', function () {
    $ruta = ListasDePrueba::xlsx(['Resumen' => [1 => ['Total', 3]], 'Precios' => [1 => ['Nombre'], 2 => ['Pañales']]]);

    expect(app(LectorDeListas::class)->hojas($ruta, FormatoLista::Xlsx))->toBe(['Resumen', 'Precios'])
        ->and(filasDe($ruta, FormatoLista::Xlsx, 'Precios'))->toBe([1 => ['Nombre'], 2 => ['Pañales']]);
});

it('una hoja que no existe es un error de la hoja', function () {
    expect(fn () => filasDe(libro([1 => ['Nombre']]), FormatoLista::Xlsx, 'Otra'))
        ->toThrow(ListaRechazada::class, 'no tiene una hoja llamada «Otra»');
});

it('una hoja con un nombre de más de 100 caracteres no es de Excel: se rechaza', function () {
    expect(rechazoDe(fn () => app(LectorDeListas::class)->hojas(libro([1 => ['x']], str_repeat('h', 101)), FormatoLista::Xlsx)))
        ->toContain('nombre anormalmente largo');
});

// --- CSV: separador y codificación -----------------------------------------------

it('decide el separador con varias líneas: un título con comas arriba no lo engaña', function () {
    $ruta = ListasDePrueba::csv("Droguería Centro, Florencia, Caquetá;\nCódigo;Nombre;Precio\n1;Pañales;8.900,50\n2;\"Toallas; x 10\";3.200\n");

    expect(LectorDeListas::separador($ruta))->toBe(';')
        ->and(filasDe($ruta, FormatoLista::Csv)[3])->toBe(['1', 'Pañales', '8.900,50']);
});

it('el separador lo decide en cuántas líneas aparece, no cuántas veces: un título con muchas comas', function () {
    $ruta = ListasDePrueba::csv("Lista de precios, noviembre, 2026, Florencia, Caquetá, Colombia, Distribuidora del Sur, S.A.S., contado, crédito\nNombre;Precio\nPañales;45900\nToallas;3200\n");

    expect(LectorDeListas::separador($ruta))->toBe(';');
});

it('el separador no cuenta lo que va entre comillas', function () {
    $ruta = ListasDePrueba::csv("\"Nombre, marca, tamaño\";Precio\n\"Toallas, Familia, x 10\";3200\n");

    expect(LectorDeListas::separador($ruta))->toBe(';');
});

it('un CSV en Windows-1252 se pasa a UTF-8 mirando el archivo entero: una Ñ en la última fila también cuenta', function () {
    $bytes = "Codigo;Nombre;Precio\n".str_repeat("7702123456780;JABON AZUL EN BARRA PRESENTACION X 3 UNIDADES;3000\n", 4_500).mb_convert_encoding("7702123456780;JABÓN AÑIL;3000\n", 'Windows-1252', 'UTF-8');
    expect(strlen($bytes))->toBeGreaterThan(256 * 1024);

    $ruta = ListasDePrueba::csv(ArchivoDeLista::csvEnUtf8($bytes));
    $filas = filasDe($ruta, FormatoLista::Csv);

    expect(end($filas))->toBe(['7702123456780', 'JABÓN AÑIL', '3000']);
});

it('un CSV en UTF-8 con BOM pierde el BOM; uno en UTF-16 («Texto Unicode» de Excel) se convierte', function () {
    $utf16 = "\xFF\xFE".mb_convert_encoding("Nombre\tPrecio\nPañales\t45900\n", 'UTF-16LE', 'UTF-8');

    expect(ArchivoDeLista::csvEnUtf8("\xEF\xBB\xBFNombre,Precio\n"))->toBe("Nombre,Precio\n")
        ->and(ArchivoDeLista::verificar(ListasDePrueba::csv($utf16), 'lista.txt'))->toBe(FormatoLista::Csv)
        ->and(filasDe(ListasDePrueba::csv(ArchivoDeLista::csvEnUtf8($utf16)), FormatoLista::Csv))->toBe([1 => ['Nombre', 'Precio'], 2 => ['Pañales', '45900']]);
});

it('las columnas se nombran como en Excel', function () {
    expect(ColumnaDeLista::letraDe(0))->toBe('A')->and(ColumnaDeLista::letraDe(25))->toBe('Z')
        ->and(ColumnaDeLista::letraDe(26))->toBe('AA')->and(ColumnaDeLista::letraDe(701))->toBe('ZZ');
});

// --- Precios como vienen en las listas -------------------------------------------

it('lee los precios escritos en formato colombiano', function (string $escrito, string $esperado) {
    expect(PrecioDeLista::aTexto($escrito))->toBe($esperado);
})->with([
    'con signo y punto de miles' => ['$ 12.500', '12500.00'],
    'millones' => ['1.250.000', '1250000.00'],
    'miles y centavos' => ['12.500,50', '12500.50'],
    'coma decimal' => ['12500,5', '12500.50'],
    'punto decimal' => ['12500.5', '12500.50'],
    'con la sigla' => ['45900 COP', '45900.00'],
]);

it('rechaza el precio escrito ambiguo, el que no es un número, el cero y el de demasiadas cifras', function (string $escrito, string $mensaje) {
    expect(fn () => PrecioDeLista::aTexto($escrito))->toThrow(InvalidArgumentException::class, $mensaje);
})->with([
    'coma de miles en inglés' => ['12,500', 'coma de miles o de decimales'],
    'texto' => ['consultar', 'no es un precio'],
    'cero' => ['0', 'mayor que cero'],
    'un código en la columna del precio' => ['12345678901', 'demasiadas cifras'],
]);

it('un precio que es número de Excel no pasa por la regla del punto de miles y se redondea al centavo', function () {
    expect(PrecioDeLista::deNumero(950.125))->toStartWith('950.1')
        ->and(PrecioDeLista::deNumero(10373.4035))->toBe('10373.40')
        ->and(PrecioDeLista::deNumero(45900))->toBe('45900.00')
        ->and(fn () => PrecioDeLista::deNumero(-5))->toThrow(InvalidArgumentException::class, 'negativo');
});

// --- Cada fila, interpretada ---------------------------------------------------------

beforeEach(function () {
    $this->mapeo = ['codigo_barras' => 0, 'cum' => 1, 'nombre' => 2, 'precio' => 3, 'categoria' => 4];
    $this->interprete = new InterpreteDeFilas($this->mapeo, ['panales' => 7, 'aseo personal' => 8], null);
});

it('interpreta una fila buena con los valores que guarda el sistema', function () {
    $fila = $this->interprete->interpretar(2, ['7702123456780', '', 'Pañales etapa 3', '$ 45.900', 'PAÑALES']);

    expect($fila->errores)->toBe([])
        ->and($fila->valor(CampoDeLista::CodigoBarras))->toBe('07702123456780')
        ->and($fila->valor(CampoDeLista::Precio))->toBe('45900.00')
        ->and($fila->categoriaId)->toBe(7);
});

it('interpreta las celdas numéricas de Excel: el código entero y el precio calculado', function () {
    $fila = $this->interprete->interpretar(2, [7702123456780, '', 'Pañales', 10373.4035, '']);

    expect($fila->errores)->toBe([])
        ->and($fila->valor(CampoDeLista::CodigoBarras))->toBe('07702123456780')
        ->and($fila->valor(CampoDeLista::Precio))->toBe('10373.40')
        ->and($fila->originales['precio'])->toBe('10373.4035');
});

it('un código de barras con decimales es un error de la celda', function () {
    expect($this->interprete->interpretar(2, [77021234.5, '', 'Pañales', 100, ''])->errores['codigo_barras'])->toContain('no lleva decimales');
});

it('una fila vacía en las columnas asignadas no es un error: se salta', function () {
    expect($this->interprete->interpretar(3, ['', '', '', '', '', 'nota al margen']))->toBeNull()
        ->and($this->interprete->interpretar(4, []))->toBeNull();
});

it('un código en notación científica es un error, nunca un código inventado', function () {
    $fila = $this->interprete->interpretar(2, ['7,70212E+12', '', 'Pañales', '45900', '']);

    expect($fila->valor(CampoDeLista::CodigoBarras))->toBeNull()
        ->and($fila->errores['codigo_barras'])->toContain('notación científica');
});

it('marca cada celda que falla con su motivo', function () {
    $fila = $this->interprete->interpretar(4, ['7702123456781', '2007/77', 'Pañales', '12,500', 'Juguetes']);

    expect(array_keys($fila->errores))->toEqualCanonicalizing(['codigo_barras', 'cum', 'precio', 'categoria'])
        ->and($fila->errores['codigo_barras'])->toContain('dígito de control')
        ->and($fila->errores['cum'])->toContain('expediente-consecutivo')
        ->and($fila->errores['categoria'])->toContain('«Juguetes»')
        ->and($fila->errores['categoria'])->not->toContain('cree');
});

it('una fila sin código, CUM ni nombre no se sabe qué producto es; una sin precio, tampoco se importa', function () {
    $sinNada = $this->interprete->interpretar(5, ['', '', '', '45900', 'Pañales']);
    $sinPrecio = $this->interprete->interpretar(6, ['', '', 'Pañales', '', '']);

    expect($sinNada->errores)->toHaveKey('fila')
        ->and($sinPrecio->errores['precio'])->toBe('Falta el precio de venta.');
});

it('el CUM se normaliza como lo trae el INVIMA', function () {
    expect($this->interprete->interpretar(2, ['', '020077715-01', 'Dolex', '3000', ''])->valor(CampoDeLista::Cum))->toBe('20077715-1');
});

it('una categoría «Medicamentos» no es un error ni dice nada: no lleva categoría', function (string $escrita) {
    $fila = $this->interprete->interpretar(2, ['', '', 'Acetaminofén 500 mg', '3000', $escrita]);

    expect($fila->errores)->not->toHaveKey('categoria')->and($fila->categoriaId)->toBeNull();
})->with(['Medicamentos', 'MEDICAMENTO', 'medicamentos genéricos']);

it('las filas sin categoría toman la categoría por defecto', function () {
    $interprete = new InterpreteDeFilas($this->mapeo, ['panales' => 7], 7);

    expect($interprete->interpretar(2, ['', '', 'Pañales', '45900', ''])->categoriaId)->toBe(7);
});

it('un nombre más largo que el del panel es un error de la celda', function () {
    expect($this->interprete->interpretar(2, ['', '', str_repeat('x', 151), '45900', ''])->errores['nombre'])->toContain('150 caracteres');
});

it('un texto con un byte que no es UTF-8 no queda vacío sin aviso', function () {
    expect(InterpreteDeFilas::limpio("JAB\xD3N A\xD1IL"))->not->toBe('')
        ->and($this->interprete->interpretar(2, ['', '', "JAB\xD3N", '3000', ''])->valor(CampoDeLista::Nombre))->not->toBeNull();
});
