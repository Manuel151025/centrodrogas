<?php

use App\Modules\Catalogo\Actions\AnalizarLista;
use App\Modules\Catalogo\Actions\CancelarImportacion;
use App\Modules\Catalogo\Actions\ConfirmarImportacion;
use App\Modules\Catalogo\Actions\CrearReferenciaLocal;
use App\Modules\Catalogo\Actions\DecidirDuplicados;
use App\Modules\Catalogo\Actions\MapearLista;
use App\Modules\Catalogo\Actions\ResolverFilaEnRevision;
use App\Modules\Catalogo\Actions\SubirLista;
use App\Modules\Catalogo\Consultas\ReporteDeImportacion;
use App\Modules\Catalogo\Data\DatosReferenciaLocal;
use App\Modules\Catalogo\Enums\AccionDeFila;
use App\Modules\Catalogo\Enums\DecisionDuplicados;
use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Enums\ResultadoDeFila;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Jobs\ImportarListaJob;
use App\Modules\Catalogo\Livewire\ImportarLista;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\ImportacionFila;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Auditoria\Bitacora;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use PragmaRX\Google2FA\Google2FA;

/*
 * Importar una lista analizada (HU-05.3, RF05-05): cada fila hace lo que dijo
 * el análisis, con las mismas acciones del panel, en la cola y por tramos.
 * Lo que no se importa dice por qué, y nada se pisa si cambió en el panel
 * después del análisis (riesgo S3-8).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->nuevoAdministrador = function (): User {
        $administrador = User::factory()->deDrogueria($this->drogueria)->create();
        $administrador->assignRole(RolBase::Administrador->value);
        $administrador->forceFill([
            'two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt('[]'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $administrador;
    };
    $this->administrador = ($this->nuevoAdministrador)();
    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create();
    $this->vendedor->assignRole(RolBase::Vendedor->value);

    $this->panales = Categoria::factory()->create(['nombre' => 'Pañales', 'slug' => 'panales', 'activa' => true]);
    $this->acetaminofen = CatalogoMaestro::factory()->condicion(CondicionVenta::VentaLibre)->create([
        'cum' => '20077715-1', 'nombre_comercial' => 'ACETAMINOFEN 500 MG TABLETAS', 'principio_activo' => 'ACETAMINOFEN',
    ]);

    /** Sube, mapea (Código;CUM;Nombre;Marca;Precio;Categoría) y analiza. */
    $this->analizar = function (string $filas, ?int $categoria = null): Importacion {
        $ruta = tempnam(sys_get_temp_dir(), 'lista');
        file_put_contents($ruta, "Código de barras;CUM;Descripción;Marca;Precio de venta;Categoría\n".$filas);
        $importacion = app(SubirLista::class)->handle($ruta, 'lista.csv', $this->administrador->id);
        app(MapearLista::class)->handle($importacion->id, 'CSV', 1, ['codigo_barras' => 0, 'cum' => 1, 'nombre' => 2, 'marca' => 3, 'precio' => 4, 'categoria' => 5], $categoria, $this->administrador->id);

        return app(AnalizarLista::class)->handle($importacion->id, $this->administrador->id)->fresh();
    };
    $this->importar = fn (Importacion $importacion, ?User $quien = null): Importacion => app(ConfirmarImportacion::class)
        ->handle($importacion->id, ($quien ?? $this->administrador)->id)->fresh();
    $this->fila = fn (Importacion $importacion, int $numero): ImportacionFila => ImportacionFila::query()
        ->where('importacion_id', $importacion->id)->where('numero', $numero)->sole();
    $this->correrJob = fn (Importacion $importacion) => app()->call([new ImportarListaJob($importacion->id, $this->drogueria->id), 'handle']);
});

it('importa lo que dijo el análisis: crea, activa y cambia precios con las acciones del panel', function () {
    $toallas = Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Toallas húmedas', 'marca' => null, 'presentacion' => null, 'precio' => '8000.00']);
    $importacion = ($this->analizar)(";20077715-1;Dolex;;3000;\n;;Toallas húmedas;;8900;\n;;Pañales etapa 3;Winny;45900;Pañales\n");

    $importada = ($this->importar)($importacion);

    $panal = Producto::query()->where('nombre', 'Pañales etapa 3')->sole();
    $dolex = Producto::query()->where('catalogo_maestro_id', $this->acetaminofen->id)->sole();
    expect($importada)->estado->toBe(EstadoImportacion::Importada)
        ->confirmado_por->toBe($this->administrador->id)
        ->confirmado_at->not->toBeNull()
        ->terminado_at->not->toBeNull()
        ->and($panal)->categoria_id->toBe($this->panales->id)->marca->toBe('Winny')->precio->toBe('45900.00')->publicado->toBeFalse()
        ->and($dolex->precio)->toBe('3000.00')
        ->and($toallas->fresh()->precio)->toBe('8900.00')
        ->and(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::Hecho)->creo_producto->toBeTrue()->producto_id->toBe($dolex->id)
        ->and(($this->fila)($importacion, 3))->resultado->toBe(ResultadoDeFila::Hecho)->creo_producto->toBeFalse()->precio_antes->toBe('8000.00')
        ->and(($this->fila)($importacion, 4))->resultado->toBe(ResultadoDeFila::Hecho)->creo_producto->toBeTrue()->producto_id->toBe($panal->id);
});

it('cada cambio queda en la bitácora a nombre de quien confirmó, y la importación con sus conteos', function () {
    Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Toallas húmedas', 'marca' => null, 'presentacion' => null, 'precio' => '8000.00']);
    $importacion = ($this->analizar)(";20077715-1;Dolex;;3000;\n;;Toallas húmedas;;8900;\n;;Pañales etapa 3;;45900;Pañales\n;;Sin categoría;;100;\n");

    ($this->importar)($importacion);

    $bitacora = fn (string $accion) => RegistroAuditoria::query()->where('accion', $accion)->sole();
    expect($bitacora('producto.creado')->user_id)->toBe($this->administrador->id)
        ->and($bitacora('producto.activado')->user_id)->toBe($this->administrador->id)
        ->and($bitacora('producto.precio_cambiado')->user_id)->toBe($this->administrador->id)
        ->and($bitacora('importacion.confirmada'))->user_id->toBe($this->administrador->id)->modelo_id->toEqual($importacion->id)
        ->and($bitacora('importacion.terminada')->despues_json)->toMatchArray([
            'archivo' => 'lista.csv', 'huella' => $importacion->archivo_huella, 'filas' => 4,
            'hecho' => 3, 'fallo' => 1, 'ignorada' => 0, 'sin_resolver' => 0,
            'creados' => 1, 'activados' => 1, 'precios_cambiados' => 1,
        ]);
});

it('al terminar, el archivo se borra: lo importado queda en las filas', function () {
    $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n");
    $ruta = $importacion->archivo_ruta;
    Storage::disk('local')->assertExists($ruta);

    $importada = ($this->importar)($importacion);

    expect($importada->archivo_ruta)->toBeNull();
    Storage::disk('local')->assertMissing($ruta);
});

it('lo que no se importa dice por qué: sin resolver, con error u omitida, y no se crea nada', function () {
    $importacion = ($this->analizar)(";;Acetaminofen 500 caja;;3000;\n;;Sin categoría;;3000;\n;;Acetaminofen 500 frasco;;3000;\n");
    app(ResolverFilaEnRevision::class)->handle($importacion->id, ($this->fila)($importacion, 4)->id, 'omitir', null, $this->administrador->id);

    ($this->importar)($importacion);

    expect(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::SinResolver)->mensaje->toContain('no se resolvió')
        ->and(($this->fila)($importacion, 3))->resultado->toBe(ResultadoDeFila::Fallo)->mensaje->toContain('Categoría')
        ->and(($this->fila)($importacion, 4))->resultado->toBe(ResultadoDeFila::Ignorada)->mensaje->toBe('Se decidió no importarla.')
        ->and(Producto::count())->toBe(0);
});

it('si se decidió dejar los duplicados como están, su precio no cambia', function () {
    $toallas = Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Toallas húmedas', 'marca' => null, 'presentacion' => null, 'precio' => '8000.00']);
    $importacion = ($this->analizar)(";;Toallas húmedas;;8900;\n");
    app(DecidirDuplicados::class)->handle($importacion->id, DecisionDuplicados::Ignorar, $this->administrador->id);

    ($this->importar)($importacion);

    expect($toallas->fresh()->precio)->toBe('8000.00')
        ->and(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::Ignorada)->mensaje->toContain('se dejó con su precio')->precio_antes->toBeNull();
});

it('un precio que cambió en el panel después del análisis no se pisa: la fila falla y dice por qué (S3-8)', function () {
    $toallas = Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Toallas húmedas', 'marca' => null, 'presentacion' => null, 'precio' => '8000.00']);
    $importacion = ($this->analizar)(";;Toallas húmedas;;8900;\n");
    $toallas->forceFill(['precio' => '8500.00'])->save();

    ($this->importar)($importacion);

    expect($toallas->fresh()->precio)->toBe('8500.00')
        ->and(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::Fallo)->mensaje->toContain('cambió en el panel')->toContain('8.500');
});

it('el precio tachado de una promoción se conserva si sigue siendo mayor que el nuevo; si no, se quita', function () {
    $sigue = Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Toallas húmedas', 'marca' => null, 'presentacion' => null, 'precio' => '8000.00', 'precio_anterior' => '9500.00']);
    $termina = Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Crema antipañalitis', 'marca' => null, 'presentacion' => null, 'precio' => '8000.00', 'precio_anterior' => '9500.00']);
    $importacion = ($this->analizar)(";;Toallas húmedas;;8900;\n;;Crema antipañalitis;;9900;\n");

    ($this->importar)($importacion);

    expect($sigue->fresh())->precio->toBe('8900.00')->precio_anterior->toBe('9500.00')
        ->and($termina->fresh())->precio->toBe('9900.00')->precio_anterior->toBeNull()
        ->and(($this->fila)($importacion, 2)->mensaje)->toBeNull()
        ->and(($this->fila)($importacion, 3)->mensaje)->toContain('se quitó la promoción');
});

it('un producto que se retiró después del análisis no revive: la fila falla', function () {
    $toallas = Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Toallas húmedas', 'marca' => null, 'presentacion' => null, 'precio' => '8000.00']);
    $importacion = ($this->analizar)(";;Toallas húmedas;;8900;\n");
    $toallas->delete();

    ($this->importar)($importacion);

    expect(Producto::withTrashed()->find($toallas->id))->precio->toBe('8000.00')->deleted_at->not->toBeNull()
        ->and(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::Fallo)->mensaje->toContain('se retiró');
});

describe('códigos de barras', function () {
    it('el código de la fila se le enseña al producto nuevo', function () {
        $importacion = ($this->analizar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n");

        ($this->importar)($importacion);

        $panal = Producto::query()->where('nombre', 'Pañales etapa 3')->sole();
        expect(CodigoBarras::query()->where('producto_id', $panal->id)->sole()->codigo)->toBe('07702123456780')
            ->and(($this->fila)($importacion, 2))->codigo_asociado->toBeTrue()->resultado->toBe(ResultadoDeFila::Hecho);
    });

    it('a un producto sin cambios también se le enseña el código nuevo; la fila sigue «sin cambios»', function () {
        $toallas = Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Toallas húmedas', 'marca' => null, 'presentacion' => null, 'precio' => '8000.00']);
        $importacion = ($this->analizar)("7702123456780;;Toallas húmedas;;8000;\n");

        ($this->importar)($importacion);

        expect(CodigoBarras::query()->where('producto_id', $toallas->id)->count())->toBe(1)
            ->and(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::Ignorada)->codigo_asociado->toBeTrue();
    });

    it('si el código ya es de otro producto, el producto se crea igual y la fila dice que el código no se asoció', function () {
        $importacion = ($this->analizar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n");
        $otro = Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Toallas húmedas']);
        (new CodigoBarras)->forceFill(['codigo' => '07702123456780', 'producto_id' => $otro->id, 'asociado_por' => $this->administrador->id])->save();

        ($this->importar)($importacion);

        expect(Producto::query()->where('nombre', 'Pañales etapa 3')->exists())->toBeTrue()
            ->and(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::Hecho)->codigo_asociado->toBeFalse()
            ->mensaje->toContain('código de barras no se asoció')->toContain('Toallas húmedas');
    });

    it('si quien confirmó no puede asociar códigos, el producto queda y la fila dice que el código no', function () {
        $importacion = ($this->analizar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n");
        $sinRecepcion = User::factory()->deDrogueria($this->drogueria)->create();
        $sinRecepcion->givePermissionTo('productos.crear', 'precios.editar');

        ($this->importar)($importacion, $sinRecepcion);

        expect(Producto::query()->where('nombre', 'Pañales etapa 3')->exists())->toBeTrue()
            ->and(CodigoBarras::count())->toBe(0)
            ->and(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::Hecho)->mensaje->toContain('código de barras no se asoció');
    });
});

it('una fila resuelta como «no es un medicamento» se crea a nombre de quien la resolvió, con lo que confirmó', function () {
    $importacion = ($this->analizar)(";;Acetaminofen 500 caja;;3000;\n", $this->panales->id);
    $quienResolvio = ($this->nuevoAdministrador)();
    app(ResolverFilaEnRevision::class)->handle($importacion->id, ($this->fila)($importacion, 2)->id, 'no_es_medicamento', null, $quienResolvio->id);

    ($this->importar)($importacion);

    $creado = RegistroAuditoria::query()->where('accion', 'producto.creado')->sole();
    expect($creado->user_id)->toBe($quienResolvio->id)
        ->and($creado->despues_json['confirmo_que_no_es_medicamento'])->toContain('20077715-1')
        ->and(($this->fila)($importacion, 2)->resultado)->toBe(ResultadoDeFila::Hecho);
});

it('si el maestro trae un medicamento parecido después del análisis, la fila no se crea: un medicamento nunca entra como no farmacéutico (S3-1)', function () {
    $importacion = ($this->analizar)(";;Loratadina Kids;;9000;Pañales\n");
    expect(($this->fila)($importacion, 2)->accion)->toBe(AccionDeFila::Crear);
    CatalogoMaestro::factory()->condicion(CondicionVenta::VentaLibre)->create([
        'cum' => '20011111-1', 'nombre_comercial' => 'LORATADINA 5 MG/5 ML', 'principio_activo' => 'LORATADINA',
    ]);

    ($this->importar)($importacion);

    expect(Producto::count())->toBe(0)
        ->and(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::Fallo)->creo_producto->toBeFalse()->mensaje->toContain('LORATADINA 5 MG/5 ML')->toContain('créelo desde el panel')->not->toContain('analizar');
});

describe('repetir sin efecto', function () {
    it('una fila que se cae a mitad no deja nada: ni el producto sin su código, ni el resultado; al seguir se hace una vez', function () {
        $importacion = ($this->analizar)(";;Toallas;;8000;Pañales\n7702123456780;;Pañales etapa 3;;45900;Pañales\n");
        Queue::fake();
        app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);
        $caer = true;
        DB::listen(function ($consulta) use (&$caer): void {
            if ($caer && str_starts_with($consulta->sql, 'insert into `codigos_barras`')) {
                // Un error pasajero (la conexión se cayó): detiene el job, que se reintenta.
                throw new RuntimeException('MySQL server has gone away');
            }
        });

        expect(fn () => ($this->correrJob)($importacion))->toThrow(RuntimeException::class);
        expect(Producto::query()->pluck('nombre')->all())->toBe(['Toallas'])
            ->and(($this->fila)($importacion, 2)->resultado)->toBe(ResultadoDeFila::Hecho)
            ->and(($this->fila)($importacion, 3))->resultado->toBeNull()->producto_id->toBeNull()->creo_producto->toBeFalse();

        $caer = false;
        ($this->correrJob)($importacion);

        $panal = Producto::query()->where('nombre', 'Pañales etapa 3')->sole();
        expect(Producto::count())->toBe(2)
            ->and(CodigoBarras::query()->sole()->producto_id)->toBe($panal->id)
            ->and(($this->fila)($importacion, 3))->resultado->toBe(ResultadoDeFila::Hecho)->producto_id->toBe($panal->id);
    });

    it('si la fila ya tiene resultado cuando el job llega a ella (otro job la hizo), no se vuelve a hacer', function () {
        $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n");
        Queue::fake();
        app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);
        // Otro job la importa entre la lista de filas y el bloqueo de la fila.
        $otroJob = false;
        DB::listen(function ($consulta) use (&$otroJob, $importacion): void {
            if (! $otroJob && str_starts_with($consulta->sql, 'select `id` from `importacion_filas`')) {
                $otroJob = true;
                DB::table('importacion_filas')->where('importacion_id', $importacion->id)->update(['resultado' => 'hecho']);
            }
        });

        ($this->correrJob)($importacion);

        expect(Producto::count())->toBe(0)
            ->and($importacion->fresh()->estado)->toBe(EstadoImportacion::Importada);
    });

    it('lo que alguien creó o activó en el panel después del análisis no se duplica ni se toca', function () {
        $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n;20077715-1;Dolex;;3000;\n");
        $panal = Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Pañales etapa 3', 'marca' => null, 'presentacion' => null, 'precio' => '40000.00']);
        $dolex = Producto::factory()->deMaestro($this->acetaminofen)->create(['precio' => '2800.00']);

        ($this->importar)($importacion);

        expect(Producto::count())->toBe(2)
            ->and($panal->fresh()->precio)->toBe('40000.00')
            ->and($dolex->fresh()->precio)->toBe('2800.00')
            ->and(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::Ignorada)->mensaje->toContain('Ya existía')
            ->and(($this->fila)($importacion, 3))->resultado->toBe(ResultadoDeFila::Ignorada)->mensaje->toContain('Ya estaba activo');
    });

});

it('una lista larga se importa en varios jobs encadenados', function () {
    $filas = '';
    for ($i = 1; $i <= ImportarListaJob::FILAS_POR_JOB + 1; $i++) {
        $filas .= ";;Producto {$i};;1000;\n";
    }
    $importacion = ($this->analizar)($filas);
    Queue::fake();
    app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);
    Queue::assertPushed(ImportarListaJob::class, 1);

    ($this->correrJob)($importacion);
    expect($importacion->fresh()->estado)->toBe(EstadoImportacion::Importando)
        ->and(ImportacionFila::query()->where('importacion_id', $importacion->id)->whereNull('resultado')->count())->toBe(1);
    Queue::assertPushed(ImportarListaJob::class, 2);

    ($this->correrJob)($importacion);
    expect($importacion->fresh()->estado)->toBe(EstadoImportacion::Importada);
    Queue::assertPushed(ImportarListaJob::class, 2);
});

describe('confirmar y reanudar', function () {
    it('solo se confirma una lista analizada', function () {
        $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n");
        Importacion::query()->whereKey($importacion->id)->update(['estado' => EstadoImportacion::Borrador->value]);
        expect(fn () => ($this->importar)($importacion))->toThrow(ListaRechazada::class, 'analícela primero');

        Importacion::query()->whereKey($importacion->id)->update(['estado' => EstadoImportacion::Analizada->value]);
        ($this->importar)($importacion);
        expect(fn () => ($this->importar)($importacion))->toThrow(ListaRechazada::class, 'ya se importó');
    });

    it('una detenida sin error también se ofrece reanudar en la pantalla', function () {
        $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n");
        Queue::fake();
        app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);
        Importacion::query()->whereKey($importacion->id)->update(['updated_at' => now()->subMinutes(11)]);

        Livewire::withQueryParams(['lista' => $importacion->id])->actingAs($this->administrador)->test(ImportarLista::class)
            ->assertSee('no avanza hace más de diez minutos')
            ->assertSee('Reanudar la importación');
    });

    it('una que avanza no se confirma dos veces; una detenida hace diez minutos se reanuda', function () {
        $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n");
        Queue::fake();
        app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);

        expect(fn () => ($this->importar)($importacion))->toThrow(ListaRechazada::class, 'ya se está importando');

        Importacion::query()->whereKey($importacion->id)->update(['updated_at' => now()->subMinutes(11)]);
        $otro = ($this->nuevoAdministrador)();
        app(ConfirmarImportacion::class)->handle($importacion->id, $otro->id);

        // Desde la reanudación firma quien la reanudó; la bitácora guarda a los dos.
        expect($importacion->fresh()->confirmado_por)->toBe($otro->id)
            ->and(RegistroAuditoria::query()->where('accion', 'importacion.confirmada')->sole()->user_id)->toBe($this->administrador->id)
            ->and(RegistroAuditoria::query()->where('accion', 'importacion.reanudada')->sole()->user_id)->toBe($otro->id);
        Queue::assertPushed(ImportarListaJob::class, 2);
    });

    it('la importación termina una sola vez aunque dos jobs lleguen al final', function () {
        $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n");
        Queue::fake();
        app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);
        $job = new ImportarListaJob($importacion->id, $this->drogueria->id);
        $antes = Importacion::query()->find($importacion->id);

        ($this->correrJob)($importacion);
        // El segundo job leyó «importando» antes de que el primero terminara.
        (fn () => $this->terminar($antes, app(Bitacora::class), app(ReporteDeImportacion::class)))->call($job);

        expect(RegistroAuditoria::query()->where('accion', 'importacion.terminada')->count())->toBe(1);
    });

    it('un tramo que se acerca al tiempo límite deja el resto al siguiente job', function () {
        $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n;;Pañales etapa 4;;46900;Pañales\n");
        Queue::fake();
        app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);
        $job = new ImportarListaJob($importacion->id, $this->drogueria->id);
        $job->segundos = 0;

        app()->call([$job, 'handle']);

        expect(ImportacionFila::query()->where('importacion_id', $importacion->id)->whereNull('resultado')->count())->toBe(1)
            ->and($importacion->fresh()->estado)->toBe(EstadoImportacion::Importando)
            ->and(ImportarListaJob::SEGUNDOS_POR_JOB)->toBeLessThan($job->timeout - 60);
        Queue::assertPushed(ImportarListaJob::class, 2);
    });

    it('si el job falla, la importación queda detenida con un mensaje para la persona y se reanuda', function () {
        $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n");
        Queue::fake();
        app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);

        (new ImportarListaJob($importacion->id, $this->drogueria->id))->failed(new RuntimeException('SQLSTATE secreto'));
        expect($importacion->fresh())->estado->toBe(EstadoImportacion::Importando)
            ->error_importacion->toContain('error del sistema')->not->toContain('secreto');

        app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);
        expect($importacion->fresh()->error_importacion)->toBeNull();
        Queue::assertPushed(ImportarListaJob::class, 2);
    });

    it('un job de una lista que ya no se está importando no hace nada', function () {
        $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n");

        ($this->correrJob)($importacion);

        expect(Producto::count())->toBe(0)
            ->and(ImportacionFila::query()->whereNotNull('resultado')->count())->toBe(0);
    });

    it('el vendedor no importa listas', function () {
        $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n");

        expect(fn () => ($this->importar)($importacion, $this->vendedor))->toThrow(AuthorizationException::class);
        expect($importacion->fresh()->estado)->toBe(EstadoImportacion::Analizada);
    });

    it('una lista importándose o importada no se cancela, ni a mano ni con la limpieza diaria', function (EstadoImportacion $estado) {
        $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n");
        Importacion::query()->whereKey($importacion->id)->update(['estado' => $estado->value, 'updated_at' => now()->subDays(3)]);

        app(CancelarImportacion::class)->handle($importacion->id, $this->administrador->id);
        $this->artisan('catalogo:limpiar-importaciones')->assertSuccessful();

        expect($importacion->fresh()->estado)->toBe($estado)
            ->and(ImportacionFila::query()->where('importacion_id', $importacion->id)->count())->toBe(1);
    })->with([EstadoImportacion::Importando, EstadoImportacion::Importada]);
});

describe('el reporte', function () {
    beforeEach(function () {
        $this->leerReporte = function (Importacion $importacion): array {
            $ruta = tempnam(sys_get_temp_dir(), 'reporte');
            app(ReporteDeImportacion::class)->xlsx($importacion->id, $ruta);
            $lector = new XlsxReader;
            $lector->open($ruta);
            $filas = [];
            foreach ($lector->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $fila) {
                    $filas[] = $fila->toArray();
                }
                break;
            }
            $lector->close();
            $zip = new ZipArchive;
            $zip->open($ruta);
            $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            unlink($ruta);

            return [$filas, $xml];
        };
    });

    it('trae primero lo que no se importó, con su número en el archivo, lo que decía y el motivo', function () {
        $importacion = ($this->analizar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n;;@Pañales;;x;Pañales\n;;Sin categoría;;100;\n");
        ($this->importar)($importacion);

        [$filas] = ($this->leerReporte)($importacion);

        expect($filas)->toHaveCount(4)
            ->and($filas[0])->toBe(['Fila', 'Producto', 'Código de barras', 'CUM', 'Precio', 'Qué decía el análisis', 'Resultado', 'Motivo'])
            ->and(array_column($filas, 0))->toBe(['Fila', '3', '4', '2'])
            ->and($filas[1][1])->toBe('@Pañales')
            ->and($filas[1][6])->toBe('No se pudo importar')
            ->and($filas[1][7])->toContain('Precio')
            ->and($filas[3])->toMatchArray([1 => 'Pañales etapa 3', 2 => '7702123456780', 4 => '45900', 6 => 'Importada']);
    });

    it('cada celda es texto: el código de barras no pierde cifras y nada se ejecuta como fórmula (S3-4)', function () {
        $importacion = ($this->analizar)("0007702123456780;;+SUMA(A1)*2;;x;Pañales\n");
        ($this->importar)($importacion);

        [$filas, $xml] = ($this->leerReporte)($importacion);

        expect($filas[1][1])->toBe('+SUMA(A1)*2')
            ->and($filas[1][2])->toBe('0007702123456780')
            ->and($xml)->not->toContain('<f>')->not->toContain('<f ')
            ->and($xml)->toContain('t="inlineStr"');
    });

    it('el resumen cuenta creados, activados y precios cambiados', function () {
        Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Toallas húmedas', 'marca' => null, 'presentacion' => null, 'precio' => '8000.00']);
        $importacion = ($this->analizar)(";20077715-1;Dolex;;3000;\n;;Toallas húmedas;;8900;\n;;Pañales etapa 3;;45900;Pañales\n;;Pañales etapa 4;;46900;Pañales\n;;Sin categoría;;1;\n");
        ($this->importar)($importacion);

        expect(app(ReporteDeImportacion::class)->resumen($importacion->id))->toBe([
            'porResultado' => ['hecho' => 4, 'ignorada' => 0, 'fallo' => 1, 'sin_resolver' => 0],
            'creados' => 2,
            'activados' => 1,
            'preciosCambiados' => 1,
        ]);
    });
});

it('desde la pantalla: importa, muestra lo que pasó y descarga el reporte; la URL la vuelve a abrir', function () {
    $archivo = UploadedFile::fake()->createWithContent('lista.csv', "Descripción;Precio de venta;Categoría\nPañales etapa 3;45900;Pañales\nAcetaminofen 500 caja;3000;Pañales\n");

    $pantalla = Livewire::actingAs($this->administrador)->test(ImportarLista::class)
        ->set('archivo', $archivo)
        ->call('verVistaPrevia')
        ->call('analizar')
        ->assertSee('La fila sin resolver no se importa.')
        ->assertSee('Importar la lista')
        ->call('importar')
        ->assertHasNoErrors()
        ->assertSee('Lista importada')
        ->assertSee('Productos creados')
        ->assertDontSee('Descartar y subir otra');

    $pantalla->call('descargarReporte')->assertFileDownloaded('reporte-lista.xlsx');

    $importacion = Importacion::query()->sole();
    Livewire::withQueryParams(['lista' => $importacion->id])->actingAs($this->administrador)->test(ImportarLista::class)
        ->assertSet('importacionId', $importacion->id)
        ->assertSee('Lista importada');
});

it('desde la pantalla: con los duplicados «como están», el resumen no dice que cambian de precio', function () {
    Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Toallas', 'marca' => null, 'presentacion' => null, 'precio' => '9000.00']);
    $archivo = UploadedFile::fake()->createWithContent('lista.csv', "Descripción;Precio de venta;Categoría\nToallas;8000;Pañales\n");

    Livewire::actingAs($this->administrador)->test(ImportarLista::class)
        ->set('archivo', $archivo)
        ->call('verVistaPrevia')
        ->call('analizar')
        ->assertSee('Ya existe: cambia el precio')
        ->set('duplicados', 'ignorar')
        ->assertSee('Ya existe: se deja con su precio')
        ->assertDontSee('Ya existe: cambia el precio')
        ->assertSee('Los que ya existen se dejan con su precio.');
});

it('desde la pantalla: una importación detenida se reanuda con el botón', function () {
    $importacion = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n");
    Queue::fake();
    app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);
    (new ImportarListaJob($importacion->id, $this->drogueria->id))->failed(null);

    Livewire::withQueryParams(['lista' => $importacion->id])->actingAs($this->administrador)->test(ImportarLista::class)
        ->assertSee('La importación se detuvo')
        ->call('importar')
        ->assertHasNoErrors()
        ->assertDontSee('La importación se detuvo')
        ->assertSee('0 de 1 filas importadas');
    Queue::assertPushed(ImportarListaJob::class, 2);
});

// --- Lo que encontró la revisión con contexto limpio ------------------------------------

it('un error del sistema en una fila no detiene la lista: esa fila no se importa y las demás sí', function () {
    $importacion = ($this->analizar)(";;Toallas;;8000;Pañales\n7702123456780;;Pañales etapa 3;;45900;Pañales\n;;Crema;;9000;Pañales\n");
    DB::listen(function ($consulta): void {
        if (str_starts_with($consulta->sql, 'insert into `codigos_barras`')) {
            throw new RuntimeException('falla inesperada');
        }
    });

    $importada = ($this->importar)($importacion);

    expect($importada->estado)->toBe(EstadoImportacion::Importada)
        ->and(Producto::query()->orderBy('nombre')->pluck('nombre')->all())->toBe(['Crema', 'Toallas'])
        ->and(($this->fila)($importacion, 3))->resultado->toBe(ResultadoDeFila::Fallo)->producto_id->toBeNull()
        ->mensaje->toContain('error del sistema')->not->toContain('falla inesperada')
        ->and(($this->fila)($importacion, 4)->resultado)->toBe(ResultadoDeFila::Hecho);
});

it('el mismo nombre con otra marca es otro producto: se crea, y el de la otra marca no se toca', function () {
    $winny = Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Pañales etapa 3', 'marca' => 'Winny', 'presentacion' => null, 'precio' => '45900.00']);
    $importacion = ($this->analizar)(";;Pañales etapa 3;Huggies;52900;Pañales\n");

    ($this->importar)($importacion);

    expect($winny->fresh()->precio)->toBe('45900.00')
        ->and(Producto::query()->where('marca', 'Huggies')->sole()->precio)->toBe('52900.00')
        ->and(($this->fila)($importacion, 2)->resultado)->toBe(ResultadoDeFila::Hecho);
});

it('un medicamento que el regente fusionó después del análisis no se activa, y la lista sigue', function () {
    $importacion = ($this->analizar)(";20077715-1;Dolex;;3000;\n;;Pañales etapa 3;;45900;Pañales\n");
    $otro = CatalogoMaestro::factory()->condicion(CondicionVenta::VentaLibre)->create(['cum' => '20077715-2']);
    $this->acetaminofen->forceFill(['fusionada_con' => $otro->id])->save();

    $importada = ($this->importar)($importacion);

    expect($importada->estado)->toBe(EstadoImportacion::Importada)
        ->and(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::Fallo)->mensaje->toContain('cambió en el maestro')
        ->and(($this->fila)($importacion, 3)->resultado)->toBe(ResultadoDeFila::Hecho);
});

it('un medicamento retirado que la lista trae vuelve a activarse, y la fila lo dice', function () {
    $retirado = Producto::factory()->deMaestro($this->acetaminofen)->create(['precio' => '2500.00']);
    $retirado->delete();
    $importacion = ($this->analizar)(";20077715-1;Dolex;;3000;\n");

    ($this->importar)($importacion);

    expect($retirado->fresh())->deleted_at->toBeNull()->precio->toBe('3000.00')
        ->and(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::Hecho)->creo_producto->toBeTrue()
        ->mensaje->toContain('se volvió a activar');
});

it('si alguien cambia el producto mientras se importa (version), no se pisa y precio_antes no se anota', function () {
    $toallas = Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Toallas húmedas', 'marca' => null, 'presentacion' => null, 'precio' => '8000.00']);
    $importacion = ($this->analizar)(";;Toallas húmedas;;8900;\n");
    Queue::fake();
    app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);
    $panel = false;
    DB::listen(function ($consulta) use (&$panel, $toallas): void {
        if (! $panel && str_starts_with($consulta->sql, 'select * from `productos`')) {
            $panel = true;
            DB::table('productos')->where('id', $toallas->id)->update(['version' => DB::raw('version + 1')]);
        }
    });

    ($this->correrJob)($importacion);

    expect($toallas->fresh()->precio)->toBe('8000.00')
        ->and(($this->fila)($importacion, 2))->resultado->toBe(ResultadoDeFila::Fallo)->precio_antes->toBeNull()
        ->mensaje->toContain('mientras se importaba');
});

it('resolver una fila deja en la bitácora lo que se decidió y por qué, aunque no tenga parecidos (S3-1)', function () {
    $importacion = ($this->analizar)(";;Pañitos 500 MG;;9000;Pañales\n");
    $fila = ($this->fila)($importacion, 2);
    expect($fila)->accion->toBe(AccionDeFila::Revisar)->parecidos->toBeEmpty();

    app(ResolverFilaEnRevision::class)->handle($importacion->id, $fila->id, 'no_es_medicamento', null, $this->administrador->id);

    $resuelta = RegistroAuditoria::query()->where('accion', 'importacion.fila_resuelta')->sole();
    expect($resuelta->user_id)->toBe($this->administrador->id)
        ->and($resuelta->despues_json)->toMatchArray(['fila' => 2, 'nombre' => 'Pañitos 500 MG', 'decision' => 'no_es_medicamento', 'accion' => 'crear'])
        ->and($resuelta->despues_json['motivo'])->toBe($fila->motivo);
});

it('una fila confirmada como «no es un medicamento» junto a una referencia local se crea: se confirma por el id, no por el CUM que se mostró', function () {
    $regente = User::factory()->deDrogueria($this->drogueria)->create();
    PersonalSanitario::factory()->for($regente, 'usuario')->create();
    $regente->assignRole(RolBase::DirectorTecnico->value);
    app(CrearReferenciaLocal::class)->handle(new DatosReferenciaLocal(
        nombreComercial: 'DOLORFIN 500 MG', principioActivo: 'ACETAMINOFEN', concentracion: '500 mg', formaFarmaceutica: 'TABLETA',
        viaAdministracion: 'ORAL', presentacionComercial: 'CAJA X 30', titular: 'LABORATORIO NUEVO S.A.S', registroSanitario: 'INVIMA 2026M-0099999',
        venceRegistro: '2031-01-10', cumInvima: '30011111-1', condicion: CondicionVenta::VentaLibre, requiereCadenaFrio: false, precioMaximo: null, motivo: null,
    ), $regente->id, new DateTimeImmutable('now'));
    $importacion = ($this->analizar)(";;Dolorfin Kids;;9000;Pañales\n");
    $fila = ($this->fila)($importacion, 2);
    expect(array_column($fila->parecidos, 'cum'))->toContain('30011111-1');
    app(ResolverFilaEnRevision::class)->handle($importacion->id, $fila->id, 'no_es_medicamento', null, $this->administrador->id);

    ($this->importar)($importacion);

    expect(($this->fila)($importacion, 2)->resultado)->toBe(ResultadoDeFila::Hecho)
        ->and(Producto::query()->where('nombre', 'Dolorfin Kids')->exists())->toBeTrue();
});

it('desde la pantalla: las listas recientes llevan a su resultado, sin las canceladas', function () {
    $importada = ($this->analizar)(";;Pañales etapa 3;;45900;Pañales\n");
    ($this->importar)($importada);
    $cancelada = ($this->analizar)(";;Toallas;;8000;Pañales\n");
    app(CancelarImportacion::class)->handle($cancelada->id, $this->administrador->id);

    Livewire::actingAs($this->administrador)->test(ImportarLista::class)
        ->assertSee('Listas recientes')
        ->assertSee('Importada')
        ->assertSee(route('panel.productos.importar', ['lista' => $importada->id]))
        ->assertDontSee(route('panel.productos.importar', ['lista' => $cancelada->id]));
});

it('si quien confirmó ya no puede importar, la importación se detiene sin tocar nada y otro administrador la reanuda', function () {
    $importacion = ($this->analizar)(';;Pañales etapa 3;;45900;Pañales
');
    Queue::fake();
    app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);
    $this->administrador->forceFill(['activo' => false])->save();

    $job = new ImportarListaJob($importacion->id, $this->drogueria->id);
    $enLaCola = Mockery::mock(QueueJob::class);
    $enLaCola->shouldReceive('fail')->once()->with(Mockery::type(AuthorizationException::class));
    $job->setJob($enLaCola);
    app()->call([$job, 'handle']);
    $job->failed(new AuthorizationException('negado'));

    expect(Producto::count())->toBe(0)
        ->and($importacion->fresh()->error_importacion)->toContain('Otro administrador puede reanudarla');

    $otro = ($this->nuevoAdministrador)();
    app(ConfirmarImportacion::class)->handle($importacion->id, $otro->id);
    ($this->correrJob)($importacion);
    expect(RegistroAuditoria::query()->where('accion', 'producto.creado')->sole()->user_id)->toBe($otro->id);
});
