<?php

use App\Modules\Catalogo\Actions\AnalizarLista;
use App\Modules\Catalogo\Actions\CambiarPrecio;
use App\Modules\Catalogo\Actions\ConfirmarImportacion;
use App\Modules\Catalogo\Actions\DeshacerImportacion;
use App\Modules\Catalogo\Actions\MapearLista;
use App\Modules\Catalogo\Actions\SubirLista;
use App\Modules\Catalogo\Consultas\ReporteDeImportacion;
use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Enums\ResultadoDeDeshacer;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Jobs\DeshacerImportacionJob;
use App\Modules\Catalogo\Livewire\ImportarLista;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\ImportacionFila;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\DescontarPorFefo;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Auditoria\Bitacora;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use App\Support\Trazabilidad\CorrelationId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use PragmaRX\Google2FA\Google2FA;

/*
 * Deshacer una importación en las 24 horas siguientes (HU-05.4, RF05-11):
 * lo que creó se retira, los precios vuelven y los códigos se quitan, con
 * las acciones del panel. Lo que tuvo inventario o cambió después no se toca.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);
    $this->administrador->forceFill([
        'two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt('[]'),
        'two_factor_confirmed_at' => now(),
    ])->save();
    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create();
    $this->vendedor->assignRole(RolBase::Vendedor->value);

    $this->panales = Categoria::factory()->create(['nombre' => 'Pañales', 'slug' => 'panales', 'activa' => true]);
    $this->acetaminofen = CatalogoMaestro::factory()->condicion(CondicionVenta::VentaLibre)->create([
        'cum' => '20077715-1', 'nombre_comercial' => 'ACETAMINOFEN 500 MG TABLETAS', 'principio_activo' => 'ACETAMINOFEN',
    ]);
    $this->producto = fn (array $atributos): Producto => Producto::factory()->create([
        'categoria_id' => $this->panales->id, 'marca' => null, 'presentacion' => null, ...$atributos,
    ]);

    /** Sube, mapea (Código;CUM;Nombre;Marca;Precio;Categoría), analiza e importa. */
    $this->importar = function (string $filas): Importacion {
        $ruta = tempnam(sys_get_temp_dir(), 'lista');
        file_put_contents($ruta, "Código de barras;CUM;Descripción;Marca;Precio de venta;Categoría\n".$filas);
        $importacion = app(SubirLista::class)->handle($ruta, 'lista.csv', $this->administrador->id);
        app(MapearLista::class)->handle($importacion->id, 'CSV', 1, ['codigo_barras' => 0, 'cum' => 1, 'nombre' => 2, 'marca' => 3, 'precio' => 4, 'categoria' => 5], null, $this->administrador->id);
        app(AnalizarLista::class)->handle($importacion->id, $this->administrador->id);

        return app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id)->fresh();
    };
    $this->deshacer = fn (Importacion $importacion, ?User $quien = null): Importacion => app(DeshacerImportacion::class)
        ->handle($importacion->id, ($quien ?? $this->administrador)->id)->fresh();
    $this->fila = fn (Importacion $importacion, int $numero): ImportacionFila => ImportacionFila::query()
        ->where('importacion_id', $importacion->id)->where('numero', $numero)->sole();
    $this->correrJob = fn (Importacion $importacion) => app()->call([new DeshacerImportacionJob($importacion->id, $this->drogueria->id), 'handle']);
    $this->vender = fn (Producto $producto) => (function () use ($producto) {
        Lote::factory()->deProducto($producto->id, $this->drogueria->id)->conUnidades(2)->venceEl('2027-06-30')->create();
        app(DescontarPorFefo::class)->handle([$producto->id => 2], new DateTimeImmutable('today'), $this->administrador->id, 'venta_mostrador', 'V-'.$producto->id);
    })();
});

it('deshace lo que hizo: retira lo creado y activado, devuelve los precios con su tachado y quita los códigos', function () {
    $toallas = ($this->producto)(['nombre' => 'Toallas húmedas', 'precio' => '8000.00', 'precio_anterior' => '9500.00']);
    $crema = ($this->producto)(['nombre' => 'Crema', 'precio' => '9000.00']);
    $importacion = ($this->importar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n;20077715-1;Dolex;;3000;\n;;Toallas húmedas;;8900;\n7702123456797;;Crema;;9000;\n");
    $panal = Producto::query()->where('nombre', 'Pañales etapa 3')->sole();
    $dolex = Producto::query()->where('catalogo_maestro_id', $this->acetaminofen->id)->sole();
    expect(CodigoBarras::count())->toBe(2)->and($toallas->fresh()->precio)->toBe('8900.00');

    $deshecha = ($this->deshacer)($importacion);

    expect($deshecha)->estado->toBe(EstadoImportacion::Deshecha)->deshecha_por->toBe($this->administrador->id)->deshecha_at->not->toBeNull()
        ->and(Producto::withTrashed()->find($panal->id)->trashed())->toBeTrue()
        ->and(Producto::withTrashed()->find($dolex->id)->trashed())->toBeTrue()
        ->and($toallas->fresh())->precio->toBe('8000.00')->precio_anterior->toBe('9500.00')
        ->and($crema->fresh()->trashed())->toBeFalse()
        ->and(CodigoBarras::count())->toBe(0)
        ->and(ImportacionFila::query()->where('importacion_id', $importacion->id)->where('deshecho', ResultadoDeDeshacer::Deshecha->value)->count())->toBe(4);
});

it('cada cambio queda en la bitácora con el correlation_id de la reversión, y la reversión con sus conteos', function () {
    $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n;;Pañales etapa 4;;46900;Pañales\n");
    Context::add(CorrelationId::CLAVE, 'reversion-1');

    ($this->deshacer)($importacion);

    $retiros = RegistroAuditoria::query()->where('accion', 'producto.retirado')->get();
    expect($retiros)->toHaveCount(2)
        ->and($retiros->pluck('correlation_id')->unique()->all())->toBe(['reversion-1'])
        ->and(RegistroAuditoria::query()->where('accion', 'importacion.deshacer')->sole()->user_id)->toBe($this->administrador->id)
        ->and(RegistroAuditoria::query()->where('accion', 'importacion.deshecha')->sole()->despues_json)->toMatchArray(['deshechas' => 2, 'no_se_pudo' => 0]);
});

it('un producto que tuvo inventario después de importarse no se retira, ni se le quita el código', function () {
    $importacion = ($this->importar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n");
    $panal = Producto::query()->where('nombre', 'Pañales etapa 3')->sole();
    ($this->vender)($panal);

    ($this->deshacer)($importacion);

    expect($panal->fresh()->trashed())->toBeFalse()
        ->and(CodigoBarras::query()->where('producto_id', $panal->id)->exists())->toBeTrue()
        ->and(($this->fila)($importacion, 2))->deshecho->toBe(ResultadoDeDeshacer::NoSePudo)->mensaje_deshacer->toContain('movimientos de inventario');
});

it('un medicamento que la importación reactivó vuelve a quedar retirado, aunque tuviera inventario de antes', function () {
    $dolex = Producto::factory()->deMaestro($this->acetaminofen)->create(['precio' => '2500.00']);
    $lote = Lote::factory()->deProducto($dolex->id, $this->drogueria->id)->conUnidades(0)->venceEl('2027-06-30')->create();
    DB::table('movimientos_inventario')->insert([
        'drogueria_id' => $this->drogueria->id, 'producto_id' => $dolex->id, 'lote_id' => $lote->id, 'tipo' => 'entrada_compra',
        'cantidad' => 5, 'saldo_anterior' => 0, 'saldo_nuevo' => 5, 'user_id' => $this->administrador->id, 'correlation_id' => 'compra-de-antes', 'created_at' => now()->subMonth(),
    ]);
    $dolex->delete();
    $importacion = ($this->importar)(";20077715-1;Dolex;;3000;\n");
    expect($dolex->fresh()->trashed())->toBeFalse();

    ($this->deshacer)($importacion);

    expect(Producto::withTrashed()->find($dolex->id)->trashed())->toBeTrue()
        ->and(($this->fila)($importacion, 2)->deshecho)->toBe(ResultadoDeDeshacer::Deshecha);
});

it('un precio que alguien cambió después de la importación no se devuelve', function () {
    $toallas = ($this->producto)(['nombre' => 'Toallas húmedas', 'precio' => '8000.00']);
    $importacion = ($this->importar)(";;Toallas húmedas;;8900;\n");
    app(CambiarPrecio::class)->handle($toallas->id, $toallas->fresh()->version, '9900', null, $this->administrador->id);

    ($this->deshacer)($importacion);

    expect($toallas->fresh()->precio)->toBe('9900.00')
        ->and(($this->fila)($importacion, 2))->deshecho->toBe(ResultadoDeDeshacer::NoSePudo)->mensaje_deshacer->toContain('cambió este producto después');
});

it('un código que alguien reasignó después no se quita', function () {
    $importacion = ($this->importar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n");
    $otro = ($this->producto)(['nombre' => 'Toallas húmedas']);
    CodigoBarras::query()->update(['producto_id' => $otro->id]);

    ($this->deshacer)($importacion);

    expect(CodigoBarras::query()->sole()->producto_id)->toBe($otro->id)
        ->and(($this->fila)($importacion, 2)->deshecho)->toBe(ResultadoDeDeshacer::Deshecha);
});

describe('cuándo se puede', function () {
    it('a las 24 horas justas ya no se deshace; un segundo antes, sí', function () {
        $this->freezeSecond();
        $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n");
        $this->travel(24)->hours();
        $this->travel(-1)->seconds();
        expect($importacion->fresh()->sePuedeDeshacer())->toBeTrue();
        $this->travel(1)->seconds();

        expect(fn () => ($this->deshacer)($importacion))->toThrow(ListaRechazada::class, '24 horas');
        expect(Producto::query()->where('nombre', 'Pañales etapa 3')->exists())->toBeTrue();
    });

    it('el plazo se cuenta desde que terminó, no desde que se confirmó: un minuto antes todavía se puede', function () {
        $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n");
        Importacion::query()->whereKey($importacion->id)->update(['confirmado_at' => now()->subHours(30)]);
        $this->travel(23)->hours();
        $this->travel(59)->minutes();

        expect(($this->deshacer)($importacion)->estado)->toBe(EstadoImportacion::Deshecha);
    });

    it('una que no dejó nada que deshacer no se deshace ni se ofrece', function () {
        $importacion = ($this->importar)(";;Sin categoría;;3000;\n");

        expect(fn () => ($this->deshacer)($importacion))->toThrow(ListaRechazada::class, 'nada que deshacer');
        Livewire::withQueryParams(['lista' => $importacion->id])->actingAs($this->administrador)->test(ImportarLista::class)
            ->assertSee('Lista importada')
            ->assertDontSee('¿Se equivocó de archivo');
    });

    it('una que todavía se importa no se deshace', function () {
        $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n");
        Importacion::query()->whereKey($importacion->id)->update(['estado' => EstadoImportacion::Importando->value]);

        expect(fn () => ($this->deshacer)($importacion))->toThrow(ListaRechazada::class, 'todavía se está importando');
    });

    it('una ya deshecha no se deshace otra vez, y deshacer dos veces es deshacer una', function () {
        $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n;;Toallas;;8000;Pañales\n");
        ($this->deshacer)($importacion);

        expect(fn () => ($this->deshacer)($importacion))->toThrow(ListaRechazada::class, 'ya se deshizo');

        // Un job que llega tarde (una reanudación mientras el anterior seguía) no hace nada otra vez.
        ($this->correrJob)($importacion);
        expect(RegistroAuditoria::query()->where('accion', 'producto.retirado')->count())->toBe(2)
            ->and(RegistroAuditoria::query()->where('accion', 'importacion.deshecha')->count())->toBe(1);
    });

    it('la reversión termina una sola vez aunque dos jobs lleguen al final', function () {
        $importacion = ($this->importar)(';;Pañales etapa 3;;45900;Pañales
');
        Queue::fake();
        app(DeshacerImportacion::class)->handle($importacion->id, $this->administrador->id);
        $antes = Importacion::query()->find($importacion->id);
        $job = new DeshacerImportacionJob($importacion->id, $this->drogueria->id);

        ($this->correrJob)($importacion);
        (fn () => $this->terminar($antes, app(Bitacora::class)))->call($job);

        expect(RegistroAuditoria::query()->where('accion', 'importacion.deshecha')->count())->toBe(1);
    });

    it('una lista que no se importó no se deshace', function () {
        $ruta = tempnam(sys_get_temp_dir(), 'lista');
        file_put_contents($ruta, "Descripción;Precio de venta\nPañales;45900\n");
        $subida = app(SubirLista::class)->handle($ruta, 'lista.csv', $this->administrador->id);

        expect(fn () => ($this->deshacer)($subida))->toThrow(ListaRechazada::class, 'no se ha importado');
    });

    it('el vendedor no deshace', function () {
        $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n");

        expect(fn () => ($this->deshacer)($importacion, $this->vendedor))->toThrow(AuthorizationException::class);
        expect($importacion->fresh()->estado)->toBe(EstadoImportacion::Importada);
    });

    it('si el job falla, la reversión queda detenida con un mensaje y se reanuda; detenida sin error, también', function () {
        $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n");
        Queue::fake();
        app(DeshacerImportacion::class)->handle($importacion->id, $this->administrador->id);
        expect(fn () => app(DeshacerImportacion::class)->handle($importacion->id, $this->administrador->id))->toThrow(ListaRechazada::class, 'ya se está deshaciendo');

        (new DeshacerImportacionJob($importacion->id, $this->drogueria->id))->failed(new RuntimeException('SQLSTATE secreto'));
        expect($importacion->fresh()->error_deshacer)->toContain('error del sistema')->not->toContain('secreto');
        app(DeshacerImportacion::class)->handle($importacion->id, $this->administrador->id);
        expect($importacion->fresh()->error_deshacer)->toBeNull();

        Importacion::query()->whereKey($importacion->id)->update(['updated_at' => now()->subMinutes(11)]);
        app(DeshacerImportacion::class)->handle($importacion->id, $this->administrador->id);
        Queue::assertPushed(DeshacerImportacionJob::class, 3);
        expect(RegistroAuditoria::query()->where('accion', 'importacion.deshacer_reanudado')->count())->toBe(2);
    });
});

it('un error del sistema en una fila no detiene la reversión: esa fila no se deshace y las demás sí', function () {
    $importacion = ($this->importar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n;;Toallas;;8000;Pañales\n");
    DB::listen(function ($consulta): void {
        if (str_starts_with($consulta->sql, 'delete from `codigos_barras`')) {
            throw new RuntimeException('falla inesperada');
        }
    });

    $deshecha = ($this->deshacer)($importacion);

    expect($deshecha->estado)->toBe(EstadoImportacion::Deshecha)
        ->and(Producto::query()->where('nombre', 'Pañales etapa 3')->exists())->toBeTrue()
        ->and(($this->fila)($importacion, 2))->deshecho->toBe(ResultadoDeDeshacer::NoSePudo)->mensaje_deshacer->toContain('error del sistema')
        ->and(($this->fila)($importacion, 3)->deshecho)->toBe(ResultadoDeDeshacer::Deshecha);
});

it('el reporte de una deshecha dice qué pasó al deshacer, primero lo que no se pudo', function () {
    $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n;;Pañales etapa 4;;46900;Pañales\n");
    ($this->vender)(Producto::query()->where('nombre', 'Pañales etapa 4')->sole());
    ($this->deshacer)($importacion);

    $ruta = tempnam(sys_get_temp_dir(), 'reporte');
    app(ReporteDeImportacion::class)->xlsx($importacion->id, $ruta);
    $lector = new XlsxReader;
    $lector->open($ruta);
    $filas = [];
    foreach ($lector->getSheetIterator() as $hoja) {
        foreach ($hoja->getRowIterator() as $fila) {
            $filas[] = $fila->toArray();
        }
    }
    $lector->close();

    expect($filas[0])->toContain('Al deshacer')->toContain('Motivo al deshacer')
        ->and(array_column($filas, 0))->toBe(['Fila', '3', '2'])
        ->and($filas[1][8])->toBe('No se pudo deshacer')
        ->and($filas[2][8])->toBe('Deshecha');
});

it('desde la pantalla: se ofrece deshacer en el plazo, se deshace y muestra lo que pasó; pasado el plazo no se ofrece', function () {
    $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n");

    Livewire::withQueryParams(['lista' => $importacion->id])->actingAs($this->administrador)->test(ImportarLista::class)
        ->assertSee('Deshacer la importación')
        ->call('deshacer')
        ->assertHasNoErrors()
        ->assertSee('Importación deshecha')
        ->assertSee('Se deshizo lo que la importación hizo en 1 fila')
        ->assertDontSee('¿Se equivocó de archivo');

    $otra = ($this->importar)(";;Toallas;;8000;Pañales\n");
    $this->travel(25)->hours();
    Livewire::withQueryParams(['lista' => $otra->id])->actingAs($this->administrador)->test(ImportarLista::class)
        ->assertSee('Lista importada')
        ->assertDontSee('¿Se equivocó de archivo');
});

// --- Lo que encontró la revisión con contexto limpio ------------------------------------

it('un producto creado por la importación que alguien cambió después no se retira', function () {
    $importacion = ($this->importar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n");
    $panal = Producto::query()->where('nombre', 'Pañales etapa 3')->sole();
    app(CambiarPrecio::class)->handle($panal->id, $panal->version, '43900', null, $this->administrador->id);

    ($this->deshacer)($importacion);

    expect($panal->fresh())->trashed()->toBeFalse()->precio->toBe('43900.00')
        ->and(CodigoBarras::query()->where('producto_id', $panal->id)->exists())->toBeTrue()
        ->and(($this->fila)($importacion, 2))->deshecho->toBe(ResultadoDeDeshacer::NoSePudo)->mensaje_deshacer->toContain('cambió este producto después');
});

it('una promoción abierta después de la importación, con el mismo precio, no se pisa', function () {
    $toallas = ($this->producto)(['nombre' => 'Toallas húmedas', 'precio' => '8000.00']);
    $importacion = ($this->importar)(";;Toallas húmedas;;8900;\n");
    app(CambiarPrecio::class)->handle($toallas->id, $toallas->fresh()->version, '8900', '9900', $this->administrador->id);

    ($this->deshacer)($importacion);

    expect($toallas->fresh())->precio->toBe('8900.00')->precio_anterior->toBe('9900.00')
        ->and(($this->fila)($importacion, 2)->deshecho)->toBe(ResultadoDeDeshacer::NoSePudo);
});

it('si el retiro se rechaza, el código de barras de la fila tampoco se quita: la fila se deshace entera o nada', function () {
    $importacion = ($this->importar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n");
    $panal = Producto::query()->where('nombre', 'Pañales etapa 3')->sole();
    // Unidades sin movimiento desde la importación (como un lote viejo): las detiene RetirarProducto.
    Lote::factory()->deProducto($panal->id, $this->drogueria->id)->conUnidades(2)->venceEl('2027-06-30')->create();

    ($this->deshacer)($importacion);

    expect($panal->fresh()->trashed())->toBeFalse()
        ->and(CodigoBarras::query()->where('producto_id', $panal->id)->exists())->toBeTrue()
        ->and(RegistroAuditoria::query()->where('accion', 'codigo_barras.quitado')->exists())->toBeFalse()
        ->and(($this->fila)($importacion, 2))->deshecho->toBe(ResultadoDeDeshacer::NoSePudo)->mensaje_deshacer->toContain('Todavía tiene');
});

it('el código de un medicamento, que apunta al maestro, también se quita', function () {
    $importacion = ($this->importar)("7702123456780;20077715-1;Dolex;;3000;\n");
    expect(CodigoBarras::query()->sole()->catalogo_maestro_id)->toBe($this->acetaminofen->id);

    ($this->deshacer)($importacion);

    expect(CodigoBarras::count())->toBe(0);
});

it('un código que se quitó y se volvió a asociar después de la importación no se quita, y la fila lo dice', function () {
    $importacion = ($this->importar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n");
    $toallas = ($this->producto)(['nombre' => 'Toallas húmedas', 'precio' => '8000.00']);
    $this->travel(1)->minutes();
    CodigoBarras::query()->delete();
    (new CodigoBarras)->forceFill(['codigo' => '07702123456780', 'producto_id' => $toallas->id, 'asociado_por' => $this->administrador->id])->save();

    ($this->deshacer)($importacion);

    expect(CodigoBarras::query()->sole()->producto_id)->toBe($toallas->id)
        ->and(($this->fila)($importacion, 2))->deshecho->toBe(ResultadoDeDeshacer::Deshecha)->mensaje_deshacer->toContain('se dejó como está');
});

it('una fila importada antes de que se pudiera deshacer no se toca', function () {
    $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n");
    ImportacionFila::query()->where('importacion_id', $importacion->id)->update(['version_importada' => null]);

    ($this->deshacer)($importacion);

    expect(Producto::query()->where('nombre', 'Pañales etapa 3')->exists())->toBeTrue()
        ->and(($this->fila)($importacion, 2))->deshecho->toBe(ResultadoDeDeshacer::NoSePudo)->mensaje_deshacer->toContain('antes de que las importaciones se pudieran deshacer');
});

it('al reanudarla, todo sigue con el correlation_id de la petición que la pidió', function () {
    $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n");
    Queue::fake();
    Context::add(CorrelationId::CLAVE, 'pedida');
    app(DeshacerImportacion::class)->handle($importacion->id, $this->administrador->id);
    (new DeshacerImportacionJob($importacion->id, $this->drogueria->id))->failed(new RuntimeException('caída'));

    Context::add(CorrelationId::CLAVE, 'reanudada');
    app(DeshacerImportacion::class)->handle($importacion->id, $this->administrador->id);
    ($this->correrJob)($importacion);

    expect(RegistroAuditoria::query()->where('accion', 'producto.retirado')->sole()->correlation_id)->toBe('pedida')
        ->and(RegistroAuditoria::query()->where('accion', 'importacion.deshacer_reanudado')->sole()->correlation_id)->toBe('reanudada');
});

it('si quien la pidió ya no puede, se detiene con un mensaje y otro administrador la reanuda y firma', function () {
    $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n");
    $otro = User::factory()->deDrogueria($this->drogueria)->create();
    $otro->assignRole(RolBase::Administrador->value);
    Queue::fake();
    app(DeshacerImportacion::class)->handle($importacion->id, $this->administrador->id);
    $this->administrador->forceFill(['activo' => false])->save();

    // El job no toca nada y se marca fallido de una vez, sin reintentos.
    $job = new DeshacerImportacionJob($importacion->id, $this->drogueria->id);
    $enLaCola = Mockery::mock(QueueJob::class);
    $enLaCola->shouldReceive('fail')->once()->with(Mockery::type(AuthorizationException::class));
    $job->setJob($enLaCola);
    app()->call([$job, 'handle']);
    $job->failed(new AuthorizationException('negado'));
    expect($importacion->fresh())->estado->toBe(EstadoImportacion::Deshaciendo)->error_deshacer->toContain('Otro administrador puede reanudarlo')
        ->and(Producto::query()->where('nombre', 'Pañales etapa 3')->exists())->toBeTrue();

    app(DeshacerImportacion::class)->handle($importacion->id, $otro->id);
    ($this->correrJob)($importacion);

    expect($importacion->fresh())->estado->toBe(EstadoImportacion::Deshecha)->deshecha_por->toBe($otro->id)
        ->and(RegistroAuditoria::query()->where('accion', 'producto.retirado')->sole()->user_id)->toBe($otro->id);
});

it('desde la pantalla: mientras se deshace muestra el avance, y detenida ofrece reanudar', function () {
    $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n");
    Queue::fake();
    app(DeshacerImportacion::class)->handle($importacion->id, $this->administrador->id);

    $pantalla = Livewire::withQueryParams(['lista' => $importacion->id])->actingAs($this->administrador)->test(ImportarLista::class)
        ->assertSee('Deshaciendo la importación')
        ->assertSee('0 de 1 filas revisadas');

    (new DeshacerImportacionJob($importacion->id, $this->drogueria->id))->failed(null);
    $pantalla->call('$refresh')
        ->assertSee('Puede reanudarlo')
        ->call('deshacer')
        ->assertHasNoErrors()
        ->assertDontSee('Puede reanudarlo');
    Queue::assertPushed(DeshacerImportacionJob::class, 2);
});

it('un código que se quitó y se volvió a asociar al mismo producto después de la importación no se quita', function () {
    $importacion = ($this->importar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n");
    $panal = Producto::query()->where('nombre', 'Pañales etapa 3')->sole();
    $this->travel(1)->minutes();
    CodigoBarras::query()->delete();
    (new CodigoBarras)->forceFill(['codigo' => '07702123456780', 'producto_id' => $panal->id, 'asociado_por' => $this->administrador->id])->save();

    ($this->deshacer)($importacion);

    expect(CodigoBarras::query()->sole()->producto_id)->toBe($panal->id)
        ->and(($this->fila)($importacion, 2)->mensaje_deshacer)->toContain('se dejó como está');
});

it('desde la pantalla: si no se pudo deshacer ninguna fila, lo dice así', function () {
    $importacion = ($this->importar)(";;Pañales etapa 3;;45900;Pañales\n");
    $panal = Producto::query()->where('nombre', 'Pañales etapa 3')->sole();
    app(CambiarPrecio::class)->handle($panal->id, $panal->version, '43900', null, $this->administrador->id);

    Livewire::withQueryParams(['lista' => $importacion->id])->actingAs($this->administrador)->test(ImportarLista::class)
        ->call('deshacer')
        ->assertSee('No se deshizo ninguna fila')
        ->assertSee('1 fila no se pudo deshacer')
        ->assertDontSee('Se deshizo lo que la importación hizo en');
});
