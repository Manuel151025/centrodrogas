<?php

use App\Modules\Catalogo\Actions\ImportarMaestroInvima;
use App\Modules\Catalogo\Consultas\ColaPorClasificar;
use App\Modules\Catalogo\Exceptions\ArchivoInvimaInvalido;
use App\Modules\Catalogo\Exceptions\ImportacionEnCurso;
use App\Modules\Catalogo\Jobs\ImportarMaestroInvimaJob;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Importación del maestro desde el CSV de CUM vigentes del INVIMA (HU-03.1).
 * Las filas de prueba copian lo raro del archivo real de noviembre de 2026:
 * una fila por principio activo y por rol, filas de un mismo CUM separadas,
 * «SIN DATO» pegado, fechas de relleno y unidades mal escritas.
 */

const ENCABEZADO_INVIMA = 'expediente,producto,titular,registrosanitario,fechaexpedicion,fechavencimiento,estadoregistro,expedientecum,consecutivocum,cantidadcum,descripcioncomercial,estadocum,fechaactivo,fechainactivo,muestramedica,unidad,atc,descripcionatc,viaadministracion,concentracion,principioactivo,unidadmedida,cantidad,unidadreferencia,formafarmaceutica,nombrerol,tiporol,modalidad,IUM';

/** Una fila del CSV con valores por defecto razonables. */
function filaInvima(array $cambios = []): array
{
    return array_merge([
        'expediente' => '20077715', 'producto' => 'LOSARTAN 50 MG', 'titular' => 'GENFAR S.A', 'registrosanitario' => 'INVIMA 2022M-0016115-R1',
        'fechaexpedicion' => '08/03/2015', 'fechavencimiento' => '05/31/2030', 'estadoregistro' => 'Vigente',
        'expedientecum' => '20077715', 'consecutivocum' => '1', 'cantidadcum' => '30',
        'descripcioncomercial' => 'CAJA X 30 TABLETAS', 'estadocum' => 'Activo', 'fechaactivo' => '03/03/2015', 'fechainactivo' => '',
        'muestramedica' => 'No', 'unidad' => 'U', 'atc' => 'C09CA01', 'descripcionatc' => 'LOSARTAN', 'viaadministracion' => 'ORAL',
        'concentracion' => 'A', 'principioactivo' => 'LOSARTAN POTASICO', 'unidadmedida' => 'mg', 'cantidad' => '50',
        'unidadreferencia' => 'TABLETA RECUBIERTA', 'formafarmaceutica' => 'TABLETA RECUBIERTA',
        'nombrerol' => 'GENFAR S.A', 'tiporol' => 'FABRICANTE', 'modalidad' => 'FABRICAR Y VENDER', 'IUM' => '',
    ], $cambios);
}

/** Escribe un CSV temporal con el encabezado del INVIMA y devuelve su ruta. */
function csvInvima(array $filas, string $encabezado = ENCABEZADO_INVIMA): string
{
    $ruta = tempnam(sys_get_temp_dir(), 'cum');
    $archivo = fopen($ruta, 'w');
    fputcsv($archivo, explode(',', $encabezado), escape: '');
    foreach ($filas as $fila) {
        fputcsv($archivo, array_values($fila), escape: '');
    }
    fclose($archivo);

    return $ruta;
}

beforeEach(function () {
    $this->drogueria = enDrogueria();
    $this->importar = fn (string $ruta) => app(ImportarMaestroInvima::class)->handle($ruta, null);
});

it('una combinación con filas separadas y repetidas por rol queda en una sola presentación, en orden alfabético', function () {
    $combinacion = ['expedientecum' => '20048021', 'consecutivocum' => '41', 'producto' => 'CARDIK ® 3 160/5/12.5', 'titular' => 'LABORATORIOS LEGRAND S.A.'];

    ($this->importar)(csvInvima([
        filaInvima([...$combinacion, 'principioactivo' => 'VALSARTAN', 'cantidad' => '160']),
        filaInvima(['expedientecum' => '19924285', 'consecutivocum' => '37']),
        filaInvima([...$combinacion, 'principioactivo' => 'HIDROCLOROTIAZIDA', 'cantidad' => '12.5']),
        filaInvima([...$combinacion, 'principioactivo' => 'AMLODIPINO', 'cantidad' => '5', 'viaadministracion' => 'BUCAL']),
        filaInvima([...$combinacion, 'principioactivo' => 'VALSARTAN', 'cantidad' => '160', 'tiporol' => 'IMPORTADOR', 'nombrerol' => 'OTRO']),
    ]));

    $cardik = CatalogoMaestro::query()->where('cum', '20048021-41')->sole();

    expect(CatalogoMaestro::count())->toBe(2)
        ->and($cardik->principio_activo)->toBe('AMLODIPINO + HIDROCLOROTIAZIDA + VALSARTAN')
        ->and($cardik->concentracion)->toBe('5 mg + 12.5 mg + 160 mg')
        ->and($cardik->via_administracion)->toBe('BUCAL, ORAL')
        ->and($cardik->laboratorio)->toBe('Laboratorios Legrand')
        ->and($cardik->titular_registro)->toBe('LABORATORIOS LEGRAND S.A.');
});

it('solo importa lo que se vende: ni inactivos ni muestras médicas', function () {
    $resultado = ($this->importar)(csvInvima([
        filaInvima(['consecutivocum' => '1']),
        filaInvima(['consecutivocum' => '2', 'estadocum' => 'Inactivo']),
        filaInvima(['consecutivocum' => '3', 'muestramedica' => 'Si']),
    ]));

    expect(CatalogoMaestro::pluck('cum')->all())->toBe(['20077715-1'])
        ->and($resultado->filasLeidas)->toBe(3)
        ->and($resultado->creadas)->toBe(1);
});

it('lo nuevo entra por clasificar: bajo fórmula y con cadena de frío', function () {
    ($this->importar)(csvInvima([filaInvima()]));

    $maestro = CatalogoMaestro::sole();

    expect($maestro->condicion_venta)->toBe(CondicionVenta::BajoFormula)
        ->and($maestro->requiere_cadena_frio)->toBeTrue()
        ->and($maestro->porClasificar())->toBeTrue()
        ->and($maestro->precio_maximo_regulado)->toBeNull()
        ->and($maestro->estado_cum)->toBe('Activo');
});

it('la base no admite un medicamento sin clasificar en venta libre ni sin cadena de frío', function (array $cambios) {
    $fila = CatalogoMaestro::factory()->porClasificar()->make()->getAttributes();

    expect(fn () => DB::table('catalogo_maestro')->insert(array_merge($fila, $cambios)))
        ->toThrow(QueryException::class, 'maestro_sin_clasificar_del_lado_seguro');
})->with([
    'venta libre' => [['condicion_venta' => 'venta_libre']],
    'sin cadena de frío' => [['requiere_cadena_frio' => false]],
]);

it('la base sí admite la fila por clasificar del lado seguro: la prueba anterior falla por la regla', function () {
    DB::table('catalogo_maestro')->insert(CatalogoMaestro::factory()->porClasificar()->make()->getAttributes());

    expect(CatalogoMaestro::count())->toBe(1);
});

it('limpia el relleno del INVIMA: «SIN DATO», unidades mal escritas, fechas de relleno y la razón social', function () {
    ($this->importar)(csvInvima([
        filaInvima(['consecutivocum' => '1', 'descripcioncomercial' => 'CAJA PLEGADIZASIN DATOPOR 2 TABLETAS', 'unidadmedida' => 'æg', 'cantidad' => '200', 'fechavencimiento' => '12/31/3000', 'titular' => 'LABORATORIOS LA SANTÉ S.A.']),
        filaInvima(['consecutivocum' => '2', 'unidadmedida' => 'mg.', 'unidadreferencia' => '100 ML', 'titular' => 'TECNOQUIMICAS S.A.S.']),
    ]));

    [$uno, $dos] = CatalogoMaestro::query()->orderBy('cum')->get();

    expect($uno->presentacion_comercial)->toBe('CAJA PLEGADIZA POR 2 TABLETAS')
        ->and($uno->concentracion)->toBe('200 mcg')
        ->and($uno->vence_registro)->toBeNull()
        ->and($uno->laboratorio)->toBe('Laboratorios La Santé')
        ->and($dos->concentracion)->toBe('50 mg / 100 ML')
        ->and($dos->vence_registro->format('Y-m-d'))->toBe('2030-05-31')
        ->and($dos->laboratorio)->toBe('Tecnoquimicas');
});

it('«GENFAR S.A» y «GENFAR S.A.» quedan como el mismo laboratorio', function () {
    ($this->importar)(csvInvima([
        filaInvima(['consecutivocum' => '1', 'titular' => 'GENFAR S.A']),
        filaInvima(['consecutivocum' => '2', 'titular' => 'GENFAR S.A.']),
    ]));

    expect(CatalogoMaestro::pluck('laboratorio')->unique()->all())->toBe(['Genfar']);
});

it('una fila sin registro sanitario se omite con su línea, y el resto entra', function () {
    $resultado = ($this->importar)(csvInvima([
        filaInvima(['consecutivocum' => '1']),
        filaInvima(['consecutivocum' => '2', 'registrosanitario' => 'SIN DATO']),
        filaInvima(['consecutivocum' => '3']),
    ]));

    expect(CatalogoMaestro::pluck('cum')->all())->toBe(['20077715-1', '20077715-3'])
        ->and($resultado->omitidas)->toBe([['linea' => 3, 'motivo' => 'sin registro sanitario']]);
});

it('importar dos veces el mismo archivo no cambia nada, ni siquiera la fecha de actualización', function () {
    $ruta = csvInvima([filaInvima(['consecutivocum' => '1']), filaInvima(['consecutivocum' => '2', 'fechavencimiento' => ''])]);

    ($this->importar)($ruta);
    $antes = DB::table('catalogo_maestro')->orderBy('id')->get()->toArray();

    $this->travel(5)->minutes();
    $segunda = ($this->importar)($ruta);

    expect($segunda->creadas)->toBe(0)
        ->and($segunda->actualizadas)->toBe(0)
        ->and($segunda->sinCambios)->toBe(2)
        ->and(DB::table('catalogo_maestro')->orderBy('id')->get()->toArray())->toEqual($antes);
});

it('reimportar actualiza lo que dicta el INVIMA y nunca la clasificación del regente', function () {
    ($this->importar)(csvInvima([filaInvima()]));
    CatalogoMaestro::query()->update([
        'condicion_venta' => CondicionVenta::VentaLibre->value, 'requiere_cadena_frio' => false,
        'precio_maximo_regulado' => '12000.00', 'clasificado_at' => now(),
    ]);

    $resultado = ($this->importar)(csvInvima([filaInvima(['producto' => 'LOSARTAN 50 MG NUEVO NOMBRE', 'fechavencimiento' => '01/15/2031'])]));

    $maestro = CatalogoMaestro::sole();

    expect($resultado->actualizadas)->toBe(1)
        ->and($maestro->nombre_comercial)->toBe('LOSARTAN 50 MG NUEVO NOMBRE')
        ->and($maestro->vence_registro->format('Y-m-d'))->toBe('2031-01-15')
        ->and($maestro->condicion_venta)->toBe(CondicionVenta::VentaLibre)
        ->and($maestro->requiere_cadena_frio)->toBeFalse()
        ->and($maestro->precio_maximo_regulado)->toBe('12000.00')
        ->and($maestro->porClasificar())->toBeFalse();
});

it('audita cada bloque dentro de su transacción y deja un resumen al final', function () {
    ($this->importar)(csvInvima([filaInvima(['consecutivocum' => '1']), filaInvima(['consecutivocum' => '2', 'producto' => ''])]));

    [$bloque, $resumen] = RegistroAuditoria::query()->orderBy('id')->get();

    expect($bloque->accion)->toBe('catalogo_maestro.bloque_importado')
        ->and($bloque->despues_json)->toEqual(['presentaciones' => 1, 'creadas' => 1, 'actualizadas' => 0, 'vuelven_a_clasificar' => 0])
        ->and($resumen->accion)->toBe('catalogo_maestro.importado')
        ->and($resumen->despues_json)->toEqual([
            'filas_leidas' => 2, 'presentaciones' => 1, 'creadas' => 1, 'actualizadas' => 0, 'sin_cambios' => 0,
            'vuelven_a_clasificar' => 0, 'excluidas_institucionales' => 0, 'filas_omitidas' => 1,
        ]);
});

it('si la importación falla a mitad, lo escrito quedó auditado bloque por bloque', function () {
    $filas = array_map(fn (int $i) => filaInvima(['consecutivocum' => (string) $i]), range(1, ImportarMaestroInvima::TAMANO_BLOQUE + 1));

    // El segundo bloque falla justo después de su INSERT, dentro de su transacción.
    $inserts = 0;
    DB::listen(function ($consulta) use (&$inserts) {
        if (str_starts_with($consulta->sql, 'insert into `catalogo_maestro`') && ++$inserts === 2) {
            throw new RuntimeException('falla en el segundo bloque');
        }
    });

    expect(fn () => ($this->importar)(csvInvima($filas)))->toThrow(RuntimeException::class, 'segundo bloque');

    $auditados = RegistroAuditoria::query()->where('accion', 'catalogo_maestro.bloque_importado')->get();

    expect(CatalogoMaestro::count())->toBe(ImportarMaestroInvima::TAMANO_BLOQUE)
        ->and($auditados)->toHaveCount(1)
        ->and($auditados[0]->despues_json['creadas'])->toBe(ImportarMaestroInvima::TAMANO_BLOQUE)
        ->and(RegistroAuditoria::query()->where('accion', 'catalogo_maestro.importado')->count())->toBe(0);
});

it('un archivo que no es el del INVIMA se rechaza sin tocar el maestro', function () {
    expect(fn () => ($this->importar)(csvInvima([['a', 'b']], 'nombre,precio')))->toThrow(ArchivoInvimaInvalido::class, 'expedientecum');

    expect(CatalogoMaestro::count())->toBe(0)
        ->and(RegistroAuditoria::count())->toBe(0);
});

it('una fila con menos columnas que el encabezado se omite: no se rellena con vacíos', function () {
    $ruta = csvInvima([filaInvima(['consecutivocum' => '1'])]);
    file_put_contents($ruta, "20077715,LOSARTAN,GENFAR S.A,INVIMA X,08/03/2015\n", FILE_APPEND);

    $resultado = ($this->importar)($ruta);

    expect(CatalogoMaestro::count())->toBe(1)
        ->and($resultado->omitidas)->toBe([['linea' => 3, 'motivo' => 'trae 5 columnas y el encabezado 29']]);
});

it('un valor que el INVIMA no usa en estadocum o muestramedica rechaza el archivo entero', function (array $cambio) {
    expect(fn () => ($this->importar)(csvInvima([filaInvima(['consecutivocum' => '1']), filaInvima(['consecutivocum' => '2', ...$cambio])])))
        ->toThrow(ArchivoInvimaInvalido::class, 'cambió de formato');

    expect(CatalogoMaestro::count())->toBe(0);
})->with([
    'ACTIVO en mayúsculas' => [['estadocum' => 'ACTIVO']],
    'SI en mayúsculas' => [['muestramedica' => 'SI']],
]);

it('un archivo sin ninguna presentación vendible se rechaza en vez de terminar «con éxito»', function () {
    expect(fn () => ($this->importar)(csvInvima([filaInvima(['estadocum' => 'Inactivo'])])))->toThrow(ArchivoInvimaInvalido::class, 'ninguna presentación');
});

it('lo de uso institucional o de venta prohibida no entra, aunque lo diga una sola de sus filas', function () {
    $resultado = ($this->importar)(csvInvima([
        filaInvima(['consecutivocum' => '1']),
        filaInvima(['consecutivocum' => '2', 'principioactivo' => 'A', 'descripcioncomercial' => 'CAJA X 500 TABLETAS. USO INSTITUCIONAL']),
        filaInvima(['consecutivocum' => '2', 'principioactivo' => 'B']),
        filaInvima(['consecutivocum' => '3', 'descripcioncomercial' => 'FRASCO X 30. Prohibida su venta']),
    ]));

    expect(CatalogoMaestro::pluck('cum')->all())->toBe(['20077715-1'])
        ->and($resultado->excluidas)->toBe(2)
        ->and($resultado->presentaciones)->toBe(1);
});

it('el resultado no depende del orden de las filas, aunque el titular o la concentración varíen dentro del CUM', function () {
    $filas = [
        filaInvima(['titular' => 'LAFRANCOL INTERNACIONAL S.A.S.', 'principioactivo' => 'B', 'cantidad' => '3']),
        filaInvima(['titular' => 'LABORATORIO FRANCO COLOMBIANO S.A.S.', 'principioactivo' => 'B', 'cantidad' => '2']),
        filaInvima(['titular' => 'LAFRANCOL INTERNACIONAL S.A.S.', 'principioactivo' => 'A', 'cantidad' => '1']),
    ];

    ($this->importar)(csvInvima($filas));
    $enOrden = CatalogoMaestro::sole()->only(ImportarMaestroInvima::COLUMNAS_INVIMA);

    $alReves = ($this->importar)(csvInvima(array_reverse($filas)));

    expect($alReves->actualizadas)->toBe(0)
        ->and($enOrden['titular_registro'])->toBe('LABORATORIO FRANCO COLOMBIANO S.A.S.')
        ->and($enOrden['concentracion'])->toBe('1 mg + 2 mg o 3 mg');
});

it('si cambia un dato clínico de algo ya clasificado, vuelve a por clasificar; si era de control especial, lo sigue siendo', function (CondicionVenta $antes, CondicionVenta $despues) {
    ($this->importar)(csvInvima([filaInvima()]));
    CatalogoMaestro::query()->update(['condicion_venta' => $antes->value, 'requiere_cadena_frio' => false, 'clasificado_at' => now()]);

    $resultado = ($this->importar)(csvInvima([filaInvima(['formafarmaceutica' => 'SOLUCION INYECTABLE'])]));

    $maestro = CatalogoMaestro::sole();

    expect($resultado->vuelvenAClasificar)->toBe(1)
        ->and($maestro->porClasificar())->toBeTrue()
        ->and($maestro->condicion_venta)->toBe($despues)
        ->and($maestro->requiere_cadena_frio)->toBeTrue();
})->with([
    'venta libre' => [CondicionVenta::VentaLibre, CondicionVenta::BajoFormula],
    'control especial' => [CondicionVenta::ControlEspecial, CondicionVenta::ControlEspecial],
]);

it('un cambio no clínico (el nombre, la fecha) no le quita la clasificación', function () {
    ($this->importar)(csvInvima([filaInvima()]));
    CatalogoMaestro::query()->update(['condicion_venta' => 'venta_libre', 'requiere_cadena_frio' => false, 'clasificado_at' => now()]);

    $resultado = ($this->importar)(csvInvima([filaInvima(['producto' => 'OTRO NOMBRE', 'fechavencimiento' => '01/15/2031'])]));

    expect($resultado->vuelvenAClasificar)->toBe(0)
        ->and(CatalogoMaestro::sole()->porClasificar())->toBeFalse();
});

it('no corre si hay otra importación en curso, tampoco desde la terminal', function () {
    $otra = Cache::lock(ImportarMaestroInvima::CANDADO, 60);
    $otra->get();

    try {
        expect(fn () => ($this->importar)(csvInvima([filaInvima()])))->toThrow(ImportacionEnCurso::class);
        $this->artisan('catalogo:importar-maestro', ['--archivo' => csvInvima([filaInvima()]), '--ahora' => true])->assertFailed();
    } finally {
        $otra->release();
    }

    expect(CatalogoMaestro::count())->toBe(0);

    ($this->importar)(csvInvima([filaInvima()]));
    expect(CatalogoMaestro::count())->toBe(1);
});

it('limpia también µG, æmol y el año 2099, y deja las siglas del laboratorio en mayúsculas', function () {
    ($this->importar)(csvInvima([
        filaInvima(['consecutivocum' => '1', 'unidadmedida' => 'µG', 'cantidad' => '5', 'fechavencimiento' => '12/31/2099', 'titular' => 'MSD COLOMBIA S.A.S.']),
        filaInvima(['consecutivocum' => '2', 'unidadmedida' => 'æmol', 'cantidad' => '3', 'titular' => '3M COLOMBIA S.A.']),
    ]));

    [$uno, $dos] = CatalogoMaestro::query()->orderBy('cum')->get();

    expect($uno->concentracion)->toBe('5 mcg')
        ->and($uno->vence_registro)->toBeNull()
        ->and($uno->laboratorio)->toBe('MSD Colombia')
        ->and($dos->concentracion)->toBe('3 µmol')
        ->and($dos->laboratorio)->toBe('3M Colombia');
});

it('el código ATC dice para qué sirve: no sale en ninguna serialización del maestro', function () {
    ($this->importar)(csvInvima([filaInvima()]));

    expect(CatalogoMaestro::sole()->toArray())->not->toHaveKey('codigo_atc')
        ->and(CatalogoMaestro::sole()->toJson())->not->toContain('C09CA01');
});

it('el job termina antes de que la cola lo dé por perdido', function (string $conexion) {
    expect((new ImportarMaestroInvimaJob('x', 1, null))->timeout)->toBeLessThan(config("queue.connections.{$conexion}.retry_after"));
})->with(['database', 'redis']);

it('el job importa en nombre de la droguería que lo lanzó', function () {
    app()->forgetInstance(DrogueriaActual::class);

    (new ImportarMaestroInvimaJob(csvInvima([filaInvima()]), $this->drogueria->id, null))->handle(
        app(DrogueriaActual::class), app(ImportarMaestroInvima::class),
    );

    expect(CatalogoMaestro::count())->toBe(1)
        ->and(RegistroAuditoria::query()->where('accion', 'catalogo_maestro.importado')->sole()->drogueria_id)->toBe($this->drogueria->id);
});

it('el comando descarga el archivo oficial, con nombre único, y manda la importación a la cola', function () {
    $this->app->useStoragePath(sys_get_temp_dir().'/centrodrogas-prueba-'.uniqid());
    Queue::fake();
    Http::fake(['datos.gov.co/*' => Http::response(file_get_contents(csvInvima([filaInvima()])))]);

    $this->artisan('catalogo:importar-maestro')->assertSuccessful();
    $this->artisan('catalogo:importar-maestro')->assertSuccessful();

    Http::assertSent(fn ($peticion) => str_contains($peticion->url(), 'i7cb-raxc'));
    Queue::assertPushed(ImportarMaestroInvimaJob::class, 2);
    $jobs = Queue::pushed(ImportarMaestroInvimaJob::class);

    expect($jobs->map(fn ($job) => $job->ruta)->unique())->toHaveCount(2)
        ->and($jobs->every(fn ($job) => is_readable($job->ruta) && str_starts_with($job->ruta, storage_path())))->toBeTrue()
        ->and($jobs->every(fn ($job) => $job->borrarAlTerminar && $job->drogueriaId === $this->drogueria->id))->toBeTrue()
        ->and(glob(storage_path('app/private/invima/*.parcial')))->toBe([]);
});

it('el job borra el archivo descargado al terminar, y no toca uno que pasó alguien con --archivo', function (bool $descargado) {
    $ruta = csvInvima([filaInvima()]);

    (new ImportarMaestroInvimaJob($ruta, $this->drogueria->id, null, $descargado))->handle(app(DrogueriaActual::class), app(ImportarMaestroInvima::class));

    expect(file_exists($ruta))->toBe(! $descargado);
})->with(['descargado' => true, 'de --archivo' => false]);

it('con --archivo y --ahora importa en la terminal y muestra el resumen', function () {
    $this->artisan('catalogo:importar-maestro', ['--archivo' => csvInvima([filaInvima()]), '--ahora' => true])
        ->expectsOutputToContain('Presentaciones')
        ->assertSuccessful();

    expect(CatalogoMaestro::count())->toBe(1);
});

it('con el archivo real del INVIMA, si se indica en CUM_INVIMA_REAL', function () {
    $inicio = microtime(true);
    $resultado = ($this->importar)((string) getenv('CUM_INVIMA_REAL'));
    $segundos = microtime(true) - $inicio;

    fwrite(STDERR, sprintf("\n  real: %d filas, %d presentaciones, %d omitidas, %.1f s, %.0f MB pico\n",
        $resultado->filasLeidas, $resultado->presentaciones, count($resultado->omitidas), $segundos, memory_get_peak_usage(true) / 1048576));

    $conRelleno = fn (string $columna, string $texto): int => CatalogoMaestro::query()->where($columna, 'like', "%{$texto}%")->count();

    expect($resultado->creadas)->toBe($resultado->presentaciones)
        ->and(CatalogoMaestro::count())->toBe($resultado->presentaciones)
        ->and(CatalogoMaestro::query()->whereNotNull('clasificado_at')->count())->toBe(0)
        ->and(CatalogoMaestro::query()->where('laboratorio', 'like', 'Genfar%')->distinct()->pluck('laboratorio')->all())->not->toContain('Genfar S.a', 'Genfar S.a.')
        ->and($conRelleno('presentacion_comercial', 'SIN DATO') + $conRelleno('nombre_comercial', 'SIN DATO'))->toBe(0)
        ->and($conRelleno('concentracion', 'æg'))->toBe(0)
        ->and(CatalogoMaestro::query()->whereYear('vence_registro', '>', 2060)->count())->toBe(0)
        ->and($resultado->excluidas)->toBeGreaterThan(0);

    $segunda = ($this->importar)((string) getenv('CUM_INVIMA_REAL'));

    expect($segunda->creadas + $segunda->actualizadas)->toBe(0);

    // La cola del regente (HU-03.2) sobre el maestro entero: una página y su conteo.
    $cola = app(ColaPorClasificar::class);
    $inicio = microtime(true);
    $cola->activados();
    $pagina = $cola->resto(pagina: 40);
    $milisegundos = (microtime(true) - $inicio) * 1000;
    fwrite(STDERR, sprintf("  cola: %d por clasificar, página 40 en %.0f ms\n", $pagina->total(), $milisegundos));

    expect($milisegundos)->toBeLessThan(300);
})->skip(fn () => ! is_readable((string) getenv('CUM_INVIMA_REAL')), 'Sin CUM_INVIMA_REAL: es una medición manual con el archivo de datos.gov.co');

it('lo que vuelve a clasificar porque el INVIMA cambió sus datos clínicos sale de la tienda, con constancia (HU-04.5)', function () {
    ($this->importar)(csvInvima([filaInvima()]));
    CatalogoMaestro::query()->update(['condicion_venta' => CondicionVenta::VentaLibre->value, 'requiere_cadena_frio' => false, 'clasificado_at' => now()]);
    $producto = Producto::factory()->deMaestro(CatalogoMaestro::sole())->publicado()->create();

    ($this->importar)(csvInvima([filaInvima(['principioactivo' => 'LOSARTAN POTASICO + HIDROCLOROTIAZIDA'])]));

    expect(CatalogoMaestro::sole()->porClasificar())->toBeTrue()
        ->and($producto->fresh()->publicado)->toBeFalse()
        ->and(RegistroAuditoria::query()->where('accion', 'producto.retirado_de_la_tienda')->sole()->despues_json['regla'])->toBe('SIN_CLASIFICAR');
});
