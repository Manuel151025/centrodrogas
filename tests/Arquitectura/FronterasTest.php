<?php

/*
 * Fronteras entre módulos (doc 03 §3.4 y §3.5, ADR-09).
 *
 * Si una de estas pruebas estorba, la conversación es sobre el diseño, no
 * sobre la prueba. Ninguna regla de este archivo se dio por buena sin verla
 * fallar: cada una se rompió a propósito antes de aceptarla.
 *
 * Cuatro comportamientos de Pest arch explican la forma de este archivo:
 *
 * 1. `not->toUse('X')` marca violación cuando el objetivo usa una clase que
 *    existe bajo X, aunque sea del propio objetivo. Por eso "Shared no depende
 *    de nadie" se escribe contra la lista de los demás namespaces y no contra
 *    `App\Modules`: así Shared puede usar Shared.
 *
 * 2. `toOnlyUse` es una lista de permitidos. Deja pasar lo nativo de PHP y
 *    atrapa todo lo demás, incluidos los helpers globales de Laravel
 *    (`collect()`, `now()`), sin escanear el framework entero.
 *
 * 3. Un comodín (`App\Modules\*\Actions`) lanza excepción si ninguna carpeta
 *    coincide. Por eso las reglas de forma se arman con las carpetas que
 *    existen, se omiten con un motivo visible mientras no haya ninguna y se
 *    activan solas cuando aparece la primera. `skip()` va primero porque Pest
 *    lo encadena en orden con el resto de la expectativa.
 *
 * 4. Pest arch ve dependencias, no comportamiento. Lo que no es una
 *    dependencia —leer el reloj, el PHP de un componente Livewire escrito
 *    dentro de una vista— se revisa recorriendo el árbol sintáctico.
 */

namespace Tests\Arquitectura;

use FilesystemIterator;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

const RAIZ = __DIR__.'/../..';
const APP = RAIZ.'/app';

/** @return list<string> Los módulos: una carpeta por módulo en app/Modules. */
function modulos(): array
{
    return array_map('basename', glob(APP.'/Modules/*', GLOB_ONLYDIR) ?: []);
}

/**
 * Todo lo que vive en App\ fuera del módulo dado.
 *
 * @return list<string>
 */
function ajenosA(string $modulo): array
{
    $otrosModulos = array_diff(modulos(), [$modulo]);
    $raices = array_diff(array_map('basename', glob(APP.'/*', GLOB_ONLYDIR) ?: []), ['Modules']);

    return [
        ...array_map(fn (string $m): string => "App\\Modules\\{$m}", array_values($otrosModulos)),
        ...array_map(fn (string $r): string => "App\\{$r}", array_values($raices)),
    ];
}

/**
 * Namespaces `App\Modules\<Modulo>\<subcarpeta>` de los módulos que ya la tienen.
 *
 * @return list<string>
 */
function enModulos(string $subcarpeta): array
{
    $con = array_filter(modulos(), fn (string $m): bool => is_dir(APP."/Modules/{$m}/{$subcarpeta}"));

    return array_values(array_map(
        fn (string $m): string => "App\\Modules\\{$m}\\".str_replace('/', '\\', $subcarpeta),
        $con,
    ));
}

/**
 * Los archivos .php bajo los directorios dados, vistas .blade.php incluidas.
 *
 * @return list<string>
 */
function archivosPhp(string ...$directorios): array
{
    $archivos = [];

    foreach (array_filter($directorios, 'is_dir') as $directorio) {
        $iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directorio, FilesystemIterator::SKIP_DOTS));

        foreach ($iterador as $archivo) {
            if (str_ends_with($archivo->getFilename(), '.php')) {
                $archivos[] = $archivo->getPathname();
            }
        }
    }

    sort($archivos);

    return $archivos;
}

/**
 * El árbol sintáctico del archivo con los nombres ya resueltos: los `use`, los
 * alias y los nombres con barra inicial llegan todos como nombre completo.
 *
 * @return array<Node>
 */
function arbol(string $archivo): array
{
    $nodos = (new ParserFactory)->createForHostVersion()->parse((string) file_get_contents($archivo), new Collecting) ?? [];

    return (new NodeTraverser(new NameResolver))->traverse($nodos);
}

/** `ruta/relativa.php:línea`, para que el mensaje lleve directo al código. */
function ubicacion(string $archivo, Node $nodo): string
{
    $raiz = str_replace('\\', '/', (string) realpath(RAIZ)).'/';

    return str_replace($raiz, '', str_replace('\\', '/', (string) realpath($archivo))).':'.$nodo->getStartLine();
}

/**
 * Dónde lee el código el reloj del sistema o fabrica una fecha.
 *
 * @return list<string>
 */
function lecturasDelReloj(string $archivo): array
{
    $funcionesDeReloj = [
        'time', 'microtime', 'hrtime', 'date', 'gmdate', 'idate', 'mktime', 'gmmktime',
        'strtotime', 'getdate', 'localtime', 'gettimeofday', 'date_create', 'date_create_immutable',
    ];
    $clasesDeFecha = ['datetime', 'datetimeimmutable'];

    $hallazgos = [];

    $llamadas = (new NodeFinder)->find(arbol($archivo), fn (Node $nodo): bool => $nodo instanceof Node\Expr\FuncCall
        || $nodo instanceof Node\Expr\New_
        || $nodo instanceof Node\Expr\StaticCall);

    foreach ($llamadas as $nodo) {
        $nombre = $nodo instanceof Node\Expr\FuncCall ? $nodo->name : $nodo->class;

        if (! $nombre instanceof Node\Name) {
            continue;
        }

        if ($nodo instanceof Node\Expr\FuncCall) {
            if (in_array(strtolower($nombre->toString()), $funcionesDeReloj, true)) {
                $hallazgos[] = ubicacion($archivo, $nodo).' llama a '.$nombre->toString().'()';
            }

            continue;
        }

        if (in_array(strtolower($nombre->toString()), $clasesDeFecha, true)) {
            $hallazgos[] = ubicacion($archivo, $nodo).' fabrica una fecha con '.($nodo instanceof Node\Expr\New_
                ? 'new '.$nombre->toString().'()'
                : $nombre->toString().'::'.($nodo->name instanceof Node\Identifier ? $nodo->name->toString() : '…').'()');
        }
    }

    return $hallazgos;
}

/**
 * Componentes Livewire que las reglas de arquitectura no verían: clases fuera
 * de Modules/<Modulo>/Livewire y componentes de archivo único o múltiple, el
 * formato por defecto de Livewire 4, cuyo PHP vive junto a la vista.
 *
 * @return list<string>
 */
function componentesLivewireFueraDeModulos(): array
{
    $hallazgos = [];

    foreach (archivosPhp(APP, RAIZ.'/resources/views') as $archivo) {
        foreach ((new NodeFinder)->findInstanceOf(arbol($archivo), Node\Stmt\Class_::class) as $clase) {
            if ($clase->extends === null || strcasecmp($clase->extends->toString(), 'Livewire\Component') !== 0) {
                continue;
            }

            if ($clase->name === null) {
                $hallazgos[] = ubicacion($archivo, $clase).' es un componente de archivo único o múltiple: pásalo a una clase en Modules/<Modulo>/Livewire';
            } elseif (preg_match('/^App\\\\Modules\\\\[^\\\\]+\\\\Livewire\\\\/', $clase->namespacedName->toString()) !== 1) {
                $hallazgos[] = ubicacion($archivo, $clase).' define '.$clase->namespacedName->toString().' fuera de Modules/<Modulo>/Livewire';
            }
        }
    }

    return $hallazgos;
}

// --- Núcleo ----------------------------------------------------------------

arch('Shared no depende de nadie')
    ->expect('App\Modules\Shared')
    ->not->toUse(ajenosA('Shared'));

arch('Shared es PHP puro: no usa Illuminate en absoluto')
    ->expect('App\Modules\Shared')
    ->toOnlyUse('App\Modules\Shared');

// --- Motor de reglas -------------------------------------------------------

// Puro en el sentido de §3.4 regla 4: ni base de datos, ni HTTP, ni framework,
// ni otro módulo. Recibe DTOs, devuelve un veredicto. Solo puede usar Shared.
arch('el dominio de dispensación es puro')
    ->expect('App\Modules\Dispensacion')
    ->toOnlyUse('App\Modules\Shared');

arch('Shared y Dispensacion declaran strict_types')
    ->expect(['App\Modules\Shared', 'App\Modules\Dispensacion'])
    ->toUseStrictTypes();

// El "ahora" es un dato más: entra en el DTO o en la firma como
// DateTimeImmutable. Así R08 es una comparación pura entre dos fechas y cada
// regla se prueba en cualquier fecha sin tocar el reloj.
$motor = array_values(array_filter(
    archivosPhp(APP.'/Modules/Dispensacion'),
    fn (string $archivo): bool => ! str_contains(str_replace('\\', '/', $archivo), '/Dispensacion/Tests/'),
));

test('el motor nunca consulta el reloj: el "ahora" entra por parámetro', function () use ($motor) {
    $lecturas = array_merge([], ...array_map(lecturasDelReloj(...), $motor));

    expect($lecturas)->toBe([], "El motor no lee el reloj ni fabrica fechas, las recibe:\n".implode("\n", $lecturas));
})->group('arch')->skip($motor === [], 'Dispensacion no tiene código todavía');

// --- Entre módulos ---------------------------------------------------------

arch('ningún módulo importa modelos de otro módulo', function () {
    foreach (modulos() as $modulo) {
        $modelosAjenos = array_map(
            fn (string $otro): string => "App\\Modules\\{$otro}\\Models",
            array_values(array_diff(modulos(), [$modulo])),
        );

        expect("App\\Modules\\{$modulo}")->not->toUse($modelosAjenos);
    }
});

// --- Bitácora ---------------------------------------------------------------

// La revisión de lo que entra a `auditoria` (claves prohibidas, objetos,
// largos) vive en Bitacora. Un `new RegistroAuditoria` en otro lado la salta.
arch('la bitácora solo se escribe por Bitacora')
    ->expect('App\Support\Auditoria\RegistroAuditoria')
    ->toOnlyBeUsedIn('App\Support\Auditoria');

// --- Lotes -----------------------------------------------------------------

// Un lote entra al inventario solo por la recepción técnica, con su acta
// (Res. 1403 de 2007, ADR-15). RegistrarEntrada sola no revisa empaque,
// temperatura ni registro sanitario: llamarla desde otro lado (la carga
// masiva de M05) los saltaría.
// ADR-16: el inventario inicial entra sin proveedor; solo lo registra y lo cierra su pantalla.
arch('el inventario inicial solo se registra y se cierra desde su pantalla')
    ->expect(['App\Modules\Inventario\Actions\RegistrarInventarioInicial', 'App\Modules\Inventario\Actions\CerrarInventarioInicial'])
    ->toOnlyBeUsedIn('App\Modules\Inventario\Livewire\CargarInventarioInicial');

// ADR-15 y ADR-16: un solo camino crea lotes, y solo lo usan las dos actas.
arch('los lotes entran solo por la recepción técnica o el inventario inicial')
    ->expect('App\Modules\Inventario\Actions\RegistrarEntrada')
    ->toOnlyBeUsedIn([
        'App\Modules\Inventario\Actions\RegistrarRecepcion',
        'App\Modules\Inventario\Actions\RegistrarInventarioInicial',
    ]);

// --- Forma de las clases ---------------------------------------------------

foreach (['Http/Controllers' => 'los controladores', 'Livewire' => 'los componentes Livewire'] as $carpeta => $quienes) {
    $namespaces = enModulos($carpeta);

    arch("{$quienes} no tocan Eloquent", function () use ($namespaces) {
        foreach ($namespaces as $namespace) {
            expect($namespace)->not->toUse(['Illuminate\Database', 'Illuminate\Support\Facades\DB']);
        }
    })->skip($namespaces === [], "Ningún módulo tiene {$carpeta} todavía");
}

// La regla anterior solo ve lo que se importa de Illuminate\Database; un
// componente que hace `Modelo::query()->…` no importa nada de ahí y se le
// pasaba (la revisión de HU-03.2 lo encontró). Las consultas van en Consultas/
// o en Actions/: aquí se recorre el árbol buscando consultas estáticas a modelos.
test('los componentes Livewire no consultan modelos: delegan en Consultas o Actions', function () {
    $metodosDeConsulta = ['query', 'where', 'find', 'findorfail', 'all', 'create', 'firstwhere', 'wherein', 'orderby', 'latest', 'count'];
    $hallazgos = [];

    foreach (archivosPhp(...array_map(fn (string $m): string => APP."/Modules/{$m}/Livewire", modulos())) as $archivo) {
        foreach ((new NodeFinder)->findInstanceOf(arbol($archivo), Node\Expr\StaticCall::class) as $llamada) {
            if ($llamada->name instanceof Node\Identifier && $llamada->class instanceof Node\Name
                && in_array(strtolower($llamada->name->toString()), $metodosDeConsulta, true)
                && str_contains($llamada->class->toString(), '\\Models\\')) {
                $hallazgos[] = ubicacion($archivo, $llamada).' llama a '.$llamada->class->toString().'::'.$llamada->name->toString().'()';
            }
        }
    }

    expect($hallazgos)->toBe([], "Un componente Livewire consulta un modelo directamente:\n".implode("\n", $hallazgos));
})->group('arch');

// Livewire 4 crea por defecto componentes de archivo único, con el PHP dentro
// de la vista, y `make:livewire --class` deja la clase en app/Livewire. En
// ninguno de los dos lugares los vería la regla anterior.
test('los componentes Livewire son clases dentro de un módulo', function () {
    $fuera = componentesLivewireFueraDeModulos();

    expect($fuera)->toBe([], "Este componente escapa a las reglas de arquitectura:\n".implode("\n", $fuera));
})->group('arch');

$acciones = enModulos('Actions');

arch('las acciones son finales y tienen un solo punto de entrada')
    ->skip($acciones === [], 'Ningún módulo tiene Actions todavía')
    ->expect($acciones)
    ->toBeFinal()
    ->toHaveMethod('handle')
    ->not->toHavePublicMethodsBesides(['__construct', 'handle']);
