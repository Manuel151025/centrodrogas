<?php

use App\Modules\Catalogo\Actions\CancelarImportacion;
use App\Modules\Catalogo\Actions\MapearLista;
use App\Modules\Catalogo\Actions\SubirLista;
use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\LectorDeListas;
use App\Modules\Catalogo\Livewire\ImportarLista;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Tests\ListasDePrueba;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\User;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * El administrador sube una lista, dice qué columna es qué dato y ve cómo
 * quedarían las primeras filas (HU-05.1). Nada se importa todavía: eso es
 * HU-05.3.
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

    $this->csv = function (string $contenido): string {
        $ruta = tempnam(sys_get_temp_dir(), 'lista');
        file_put_contents($ruta, $contenido);

        return $ruta;
    };
    $this->subir = fn (string $contenido, string $nombre = 'lista.csv', ?int $userId = null): Importacion => app(SubirLista::class)
        ->handle(($this->csv)($contenido), $nombre, $userId ?? $this->administrador->id);
    $this->lista = "Código;Descripción;Precio de venta;Línea\n7702123456780;Pañales etapa 3;$ 45.900;Pañales\n;Toallas húmedas;8.900;\n";
    $this->mapeoBueno = ['codigo_barras' => 0, 'nombre' => 1, 'precio' => 2, 'categoria' => 3];
    $this->mapear = fn (Importacion $importacion, array $mapeo, string $hoja = 'CSV', int $fila = 1, ?int $categoria = null, ?int $userId = null) => app(MapearLista::class)
        ->handle($importacion->id, $hoja, $fila, $mapeo, $categoria, $userId ?? $this->administrador->id);
});

/** El mensaje del rechazo, o null si no lo rechazó. */
function rechazoAlMapear(callable $hacer): ?string
{
    try {
        $hacer();
    } catch (ListaRechazada $rechazo) {
        return "{$rechazo->campo}: {$rechazo->getMessage()}";
    }

    return null;
}

// --- Subir -------------------------------------------------------------------

it('guarda la lista en disco privado con un nombre aleatorio, como borrador', function () {
    $importacion = ($this->subir)($this->lista, 'C:\\Users\\proveedor\\lista de precios.csv');

    expect($importacion->estado)->toBe(EstadoImportacion::Borrador)
        ->and($importacion->archivo_nombre)->toBe('lista de precios.csv')
        ->and($importacion->archivo_ruta)->toMatch('#^importaciones/[0-9a-f-]{36}\.csv$#')
        ->and($importacion->archivo_huella)->toBe(hash('sha256', $this->lista))
        ->and($importacion->hoja)->toBe('CSV')
        ->and($importacion->drogueria_id)->toBe($this->drogueria->id)
        ->and($importacion->user_id)->toBe($this->administrador->id);
    Storage::disk('local')->assertExists($importacion->archivo_ruta);
});

it('el vendedor no sube listas: importar crea productos y les pone precio', function () {
    expect(fn () => ($this->subir)($this->lista, 'lista.csv', $this->vendedor->id))->toThrow(AuthorizationException::class);
    expect(Importacion::count())->toBe(0)->and(Storage::disk('local')->allFiles('importaciones'))->toBe([]);
});

it('una lista de más de 5 000 filas se rechaza al subirla, no al importarla', function () {
    expect(fn () => ($this->subir)("Nombre;Precio de venta\n".str_repeat("Pañales;45900\n", 6000)))->toThrow(ListaRechazada::class, '5.000 filas');
    expect(Importacion::count())->toBe(0)->and(Storage::disk('local')->allFiles('importaciones'))->toBe([]);
});

it('un CSV en Windows-1252 se guarda en UTF-8; la huella es la del archivo como llegó', function () {
    $original = mb_convert_encoding("Nombre;Precio de venta\nJabón;3000\n", 'Windows-1252', 'UTF-8');

    $importacion = ($this->subir)($original);

    expect(Storage::disk('local')->get($importacion->archivo_ruta))->toBe("Nombre;Precio de venta\nJabón;3000\n")
        ->and($importacion->archivo_huella)->toBe(hash('sha256', $original));
});

it('un archivo rechazado no deja nada guardado', function () {
    expect(fn () => ($this->subir)("Nombre\0;Precio", 'lista.csv'))->toThrow(ListaRechazada::class);
    expect(Importacion::count())->toBe(0)->and(Storage::disk('local')->allFiles('importaciones'))->toBe([]);
});

// --- Mapear y ver la vista previa ------------------------------------------------

it('con el mapeo, muestra las filas interpretadas y guarda el mapeo para la importación', function () {
    $importacion = ($this->subir)($this->lista);

    $vista = ($this->mapear)($importacion, $this->mapeoBueno);

    expect($vista->filas)->toHaveCount(2)->and($vista->hayMas)->toBeFalse()->and($vista->conErrores())->toBe(0)
        ->and($vista->filas[0]->numero)->toBe(2)
        ->and($vista->filas[0]->valores['precio'])->toBe('45900.00')
        ->and($vista->filas[0]->categoriaId)->toBe($this->panales->id)
        ->and($importacion->fresh()->mapeo)->toEqual($this->mapeoBueno);
});

it('la vista previa son las primeras 20 filas con datos y dice si la lista sigue', function () {
    $importacion = ($this->subir)("Nombre;Precio\n".str_repeat("Pañales;45900\n;\n", 25));

    $vista = ($this->mapear)($importacion, ['nombre' => 0, 'precio' => 1]);

    expect($vista->filas)->toHaveCount(20)->and($vista->hayMas)->toBeTrue()
        ->and($vista->filas[1]->numero)->toBe(4);
});

it('exige el precio y algo que identifique el producto, y una columna por dato', function () {
    $importacion = ($this->subir)($this->lista);

    expect(rechazoAlMapear(fn () => ($this->mapear)($importacion, ['nombre' => 1])))->toContain('mapeo.precio:')
        ->and(rechazoAlMapear(fn () => ($this->mapear)($importacion, ['precio' => 2, 'categoria' => 3])))->toContain('mapeo.nombre:')
        ->and(rechazoAlMapear(fn () => ($this->mapear)($importacion, ['nombre' => 1, 'marca' => 1, 'precio' => 2])))->toContain('ya está asignada')
        ->and(rechazoAlMapear(fn () => ($this->mapear)($importacion, ['nombre' => 9, 'precio' => 2])))->toContain('mapeo.nombre: Elija una de las columnas')
        ->and(rechazoAlMapear(fn () => ($this->mapear)($importacion, ['existencias' => 4, 'nombre' => 1, 'precio' => 2])))->toContain('no existe');
});

it('la hoja tiene que ser del archivo y la fila de encabezados no puede estar vacía', function () {
    $importacion = ($this->subir)("\n\n".$this->lista);

    expect(rechazoAlMapear(fn () => ($this->mapear)($importacion, $this->mapeoBueno, 'Otra')))->toStartWith('hoja:')
        ->and(rechazoAlMapear(fn () => ($this->mapear)($importacion, $this->mapeoBueno, 'CSV', 1)))->toStartWith('filaEncabezados:')
        ->and(rechazoAlMapear(fn () => ($this->mapear)($importacion, $this->mapeoBueno, 'CSV', 21)))->toStartWith('filaEncabezados:')
        ->and(($this->mapear)($importacion, $this->mapeoBueno, 'CSV', 3)->filas)->toHaveCount(2);
});

it('la categoría por defecto tiene que ser una de las de productos, nunca la de medicamentos', function () {
    $medicamentos = Categoria::factory()->create(['nombre' => 'Medicamentos', 'slug' => 'medicamentos', 'activa' => true]);
    $importacion = ($this->subir)($this->lista);

    expect(rechazoAlMapear(fn () => ($this->mapear)($importacion, $this->mapeoBueno, 'CSV', 1, $medicamentos->id)))->toStartWith('categoria:');
    expect(($this->mapear)($importacion, ['nombre' => 1, 'precio' => 2], 'CSV', 1, $this->panales->id)->filas[1]->categoriaId)->toBe($this->panales->id);
});

it('no se mapea la lista de otra droguería', function () {
    $importacion = ($this->subir)($this->lista);
    $otra = enDrogueria(Drogueria::factory()->create(['activa' => true]));
    $otroAdministrador = User::factory()->deDrogueria($otra)->create();
    $otroAdministrador->assignRole(RolBase::Administrador->value);

    expect(rechazoAlMapear(fn () => ($this->mapear)($importacion, $this->mapeoBueno, 'CSV', 1, null, $otroAdministrador->id)))->toContain('ya no está disponible');
});

// --- Cancelar y limpiar ---------------------------------------------------------

it('cancelar borra el archivo; cancelar dos veces es cancelar una', function () {
    $importacion = ($this->subir)($this->lista);
    $ruta = $importacion->archivo_ruta;

    app(CancelarImportacion::class)->handle($importacion->id, $this->administrador->id);
    app(CancelarImportacion::class)->handle($importacion->id, $this->administrador->id);

    Storage::disk('local')->assertMissing($ruta);
    expect($importacion->fresh()->estado)->toBe(EstadoImportacion::Cancelada)
        ->and($importacion->fresh()->archivo_ruta)->toBeNull()
        ->and(rechazoAlMapear(fn () => ($this->mapear)($importacion, $this->mapeoBueno)))->toContain('ya no está disponible');
});

it('cada día se cancelan los borradores de más de un día, en todas las droguerías, y se borran sus archivos', function () {
    $viejo = ($this->subir)($this->lista);
    $reciente = ($this->subir)($this->lista);
    Importacion::query()->whereKey($viejo->id)->update(['updated_at' => now()->subHours(25)]);

    $otra = enDrogueria(Drogueria::factory()->create(['activa' => true]));
    $otroAdministrador = User::factory()->deDrogueria($otra)->create();
    $otroAdministrador->assignRole(RolBase::Administrador->value);
    $viejoDeLaOtra = ($this->subir)($this->lista, 'lista.csv', $otroAdministrador->id);
    Importacion::query()->whereKey($viejoDeLaOtra->id)->update(['updated_at' => now()->subHours(25)]);

    $this->artisan('catalogo:limpiar-importaciones')->assertSuccessful()->expectsOutput('2 borradores cancelados.');

    enDrogueria($otra);
    expect($viejoDeLaOtra->fresh()->estado)->toBe(EstadoImportacion::Cancelada);
    enDrogueria($this->drogueria);
    expect($viejo->fresh()->estado)->toBe(EstadoImportacion::Cancelada)
        ->and($reciente->fresh()->estado)->toBe(EstadoImportacion::Borrador);
    Storage::disk('local')->assertMissing($viejo->archivo_ruta);
    Storage::disk('local')->assertMissing($viejoDeLaOtra->archivo_ruta);
    Storage::disk('local')->assertExists($reciente->archivo_ruta);
});

// --- La pantalla ---------------------------------------------------------------

it('desde la pantalla: sube, sugiere las columnas por su encabezado y muestra la vista previa con los errores', function () {
    $archivo = UploadedFile::fake()->createWithContent('lista.csv', "Código de barras;Descripción;Precio de venta;Línea\n7702123456780;Pañales etapa 3;45.900;Pañales\n7,70212E+12;Toallas húmedas;8.900;Juguetes\n");

    Livewire::actingAs($this->administrador)->test(ImportarLista::class)
        ->set('archivo', $archivo)
        ->assertHasNoErrors()
        ->assertSet('mapeo', ['codigo_barras' => '0', 'nombre' => '1', 'precio' => '2', 'categoria' => '3'])
        ->assertSee('A · Código de barras')
        ->call('verVistaPrevia')
        ->assertHasNoErrors()
        ->assertSee('De las primeras 2 filas, 1 tiene errores')
        ->assertSee('notación científica')
        ->assertSee('No hay una categoría «Juguetes»')
        ->assertSee('$ 45.900');
});

it('desde la pantalla: un archivo rechazado se explica en el campo del archivo', function () {
    Livewire::actingAs($this->administrador)->test(ImportarLista::class)
        ->set('archivo', UploadedFile::fake()->createWithContent('lista.xls', 'algo'))
        ->assertHasErrors(['archivo'])
        ->assertSee('Excel 97-2003')
        ->assertSet('importacionId', null);
});

it('desde la pantalla: descartar borra la lista y vuelve a pedir un archivo', function () {
    $pantalla = Livewire::actingAs($this->administrador)->test(ImportarLista::class)
        ->set('archivo', UploadedFile::fake()->createWithContent('lista.csv', $this->lista));
    $importacion = Importacion::query()->sole();

    $pantalla->call('cancelar')->assertSet('importacionId', null)->assertSee('Archivo de la lista');

    expect($importacion->fresh()->estado)->toBe(EstadoImportacion::Cancelada);
});

it('desde la pantalla: «Precio» a secas no se sugiere como precio de venta (puede ser el costo), ni «Código» como código de barras', function () {
    Livewire::actingAs($this->administrador)->test(ImportarLista::class)
        ->set('archivo', UploadedFile::fake()->createWithContent('lista.csv', "Código;Referencia;Descripción;Precio\n123;R-9;Pañales;45900\n"))
        ->assertSet('mapeo', ['nombre' => '2']);
});

it('desde la pantalla: el archivo temporal de la subida no se queda en el servidor', function () {
    // En las pruebas, Livewire guarda las subidas temporales en su propio disco, que crea al subir.
    $pantalla = Livewire::actingAs($this->administrador)->test(ImportarLista::class)
        ->set('archivo', UploadedFile::fake()->createWithContent('lista.csv', $this->lista))
        ->assertHasNoErrors();

    expect(Storage::disk(FileUploadConfiguration::disk())->allFiles(FileUploadConfiguration::directory()))->toBe([])
        ->and($pantalla->get('archivo'))->toBeNull();
});

it('al cambiar a otra hoja, también se revisa que no pase de 5 000 filas', function () {
    $grande = [1 => ['Descripción', 'PVP']];
    for ($i = 2; $i <= LectorDeListas::FILAS_CON_DATOS_MAXIMAS + 1; $i++) {
        $grande[$i] = ['Pañales', 45900];
    }
    $ruta = ListasDePrueba::xlsx(['Resumen' => [1 => ['Descripción', 'PVP'], 2 => ['Pañales', 45900]], 'Todo' => $grande]);
    $importacion = app(SubirLista::class)->handle($ruta, 'lista.xlsx', $this->administrador->id);

    expect(rechazoAlMapear(fn () => ($this->mapear)($importacion, ['nombre' => 0, 'precio' => 1], 'Todo')))->toContain('5.000 filas')
        ->and(($this->mapear)($importacion, ['nombre' => 0, 'precio' => 1], 'Resumen')->filas)->toHaveCount(1);
});

it('desde la pantalla: un archivo de más de 5 MB se rechaza con un mensaje en español', function () {
    Livewire::actingAs($this->administrador)->test(ImportarLista::class)
        ->set('archivo', UploadedFile::fake()->create('lista.csv', 6 * 1024, 'text/csv'))
        ->assertHasErrors(['archivo'])
        ->assertSee('El archivo pasa de 5 MB')
        ->assertDontSee('validation.');
});

it('desde la pantalla: en un libro con dos hojas se elige la de los productos', function () {
    $ruta = ListasDePrueba::xlsx(['Resumen' => [1 => ['Proveedor', 'Fecha']], 'Precios' => [1 => ['Descripción', 'PVP'], 2 => ['Pañales', 45900]]]);

    Livewire::actingAs($this->administrador)->test(ImportarLista::class)
        ->set('archivo', UploadedFile::fake()->createWithContent('lista.xlsx', (string) file_get_contents($ruta)))
        ->assertSet('hojas', ['Resumen', 'Precios'])
        ->set('hoja', 'Precios')
        ->assertSet('mapeo', ['nombre' => '0', 'precio' => '1'])
        ->call('verVistaPrevia')
        ->assertHasNoErrors()
        ->assertSee('$ 45.900');
});

it('el vendedor no puede montar la pantalla, aunque llegue sin pasar por la ruta', function () {
    Livewire::actingAs($this->vendedor)->test(ImportarLista::class)->assertForbidden();
});

it('la página es solo del administrador', function () {
    $this->actingAs($this->vendedor)->get(route('panel.productos.importar'))->assertForbidden();
    $this->actingAs($this->administrador)->get(route('panel.productos.importar'))->assertOk()->assertSee('Importar una lista de productos');
});
