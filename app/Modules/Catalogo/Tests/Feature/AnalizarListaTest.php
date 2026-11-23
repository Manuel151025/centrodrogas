<?php

use App\Modules\Catalogo\Actions\AnalizarLista;
use App\Modules\Catalogo\Actions\CancelarImportacion;
use App\Modules\Catalogo\Actions\CrearReferenciaLocal;
use App\Modules\Catalogo\Actions\DecidirDuplicados;
use App\Modules\Catalogo\Actions\MapearLista;
use App\Modules\Catalogo\Actions\ResolverFilaEnRevision;
use App\Modules\Catalogo\Actions\SubirLista;
use App\Modules\Catalogo\Consultas\AnalisisDeLista;
use App\Modules\Catalogo\Consultas\ListasSubidas;
use App\Modules\Catalogo\Data\DatosReferenciaLocal;
use App\Modules\Catalogo\Enums\AccionDeFila;
use App\Modules\Catalogo\Enums\DecisionDuplicados;
use App\Modules\Catalogo\Enums\EstadoImportacion;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\ClasificadorDeFilas;
use App\Modules\Catalogo\Importacion\LectorDeListas;
use App\Modules\Catalogo\Jobs\AnalizarListaJob;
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
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * Qué haría cada fila de la lista completa (HU-05.2): se empareja con el
 * maestro y con lo que ya existe, y un medicamento nunca entra por la puerta
 * de los no farmacéuticos (riesgo S3-1). Nada se escribe todavía (HU-05.3).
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
    $this->ibuprofeno = CatalogoMaestro::factory()->condicion(CondicionVenta::VentaLibre)->conPrecioMaximo('5000.00')->create([
        'cum' => '19912345-2', 'nombre_comercial' => 'IBUPROFENO 400 MG', 'principio_activo' => 'IBUPROFENO',
    ]);

    /** Sube, mapea (Código;CUM;Nombre;Marca;Precio;Categoría) y analiza. */
    $this->analizar = function (string $filas, ?int $categoria = null): Importacion {
        $ruta = tempnam(sys_get_temp_dir(), 'lista');
        file_put_contents($ruta, "Código de barras;CUM;Descripción;Marca;Precio de venta;Categoría\n".$filas);
        $importacion = app(SubirLista::class)->handle($ruta, 'lista.csv', $this->administrador->id);
        app(MapearLista::class)->handle($importacion->id, 'CSV', 1, ['codigo_barras' => 0, 'cum' => 1, 'nombre' => 2, 'marca' => 3, 'precio' => 4, 'categoria' => 5], $categoria, $this->administrador->id);

        return app(AnalizarLista::class)->handle($importacion->id, $this->administrador->id)->fresh();
    };
    $this->fila = fn (Importacion $importacion, int $numero): ImportacionFila => ImportacionFila::query()
        ->where('importacion_id', $importacion->id)->where('numero', $numero)->sole();
    $this->codigo = fn (string $codigo, array $destino) => (new CodigoBarras)->forceFill(['codigo' => str_pad($codigo, 14, '0', STR_PAD_LEFT), 'asociado_por' => $this->administrador->id, ...$destino])->save();
});

it('analiza en la cola la lista completa sin crear ni cambiar ningún producto', function () {
    $existente = Producto::factory()->create(['nombre' => 'Toallas húmedas', 'marca' => null, 'presentacion' => null, 'precio' => '8000.00']);

    $importacion = ($this->analizar)(";20077715-1;Dolex;;3000;\n;;Toallas húmedas;;8900;\n;;Pañales etapa 3;Winny;45900;Pañales\n");

    expect($importacion->estado)->toBe(EstadoImportacion::Analizada)
        ->and($importacion->filas_analizadas)->toBe(3)
        ->and(Producto::count())->toBe(1)
        ->and($existente->fresh()->precio)->toBe('8000.00');
});

it('una fila con el CUM de un medicamento que no se vende se activa, y el nombre de la fila no cuenta', function () {
    $importacion = ($this->analizar)(";20077715-1;Cualquier nombre;;3000;\n");

    $fila = ($this->fila)($importacion, 2);
    expect($fila->accion)->toBe(AccionDeFila::Activar)->and($fila->catalogo_maestro_id)->toBe($this->acetaminofen->id);
});

it('una fila de un medicamento que ya se vende es un duplicado: cambia el precio, o no hay nada que hacer', function () {
    $producto = Producto::factory()->deMaestro($this->acetaminofen)->create(['precio' => '2500.00']);

    $importacion = ($this->analizar)(";20077715-1;Dolex;;3000;\n");
    $igual = ($this->analizar)(";20077715-1;Dolex;;2.500;\n");

    expect(($this->fila)($importacion, 2))->accion->toBe(AccionDeFila::Actualizar)->producto_id->toBe($producto->id)->precio_actual->toBe('2500.00')
        ->and(($this->fila)($igual, 2)->accion)->toBe(AccionDeFila::SinCambios);
});

it('el código de barras aprendido manda: una fila con ese código es ese producto aunque diga otro nombre', function () {
    $panal = Producto::factory()->create(['nombre' => 'Pañales etapa 3', 'precio' => '45900.00']);
    ($this->codigo)('7702123456780', ['producto_id' => $panal->id]);
    ($this->codigo)('7702123456797', ['catalogo_maestro_id' => $this->acetaminofen->id]);

    $importacion = ($this->analizar)("7702123456780;;Otro nombre;;47000;\n7702123456797;;Dolex;;3000;\n");

    expect(($this->fila)($importacion, 2))->accion->toBe(AccionDeFila::Actualizar)->producto_id->toBe($panal->id)
        ->and(($this->fila)($importacion, 3))->accion->toBe(AccionDeFila::Activar)->catalogo_maestro_id->toBe($this->acetaminofen->id);
});

it('si el código y el CUM dicen medicamentos distintos, es un error: no se adivina', function () {
    ($this->codigo)('7702123456797', ['catalogo_maestro_id' => $this->acetaminofen->id]);

    $fila = ($this->fila)(($this->analizar)("7702123456797;19912345-2;Ibuprofeno;;3000;\n"), 2);

    expect($fila->accion)->toBe(AccionDeFila::Error)->and($fila->errores['codigo_barras'])->toContain('ACETAMINOFEN')->toContain('IBUPROFENO');
});

it('si el código es de un producto y el CUM de un medicamento, es un error', function () {
    $panal = Producto::factory()->create(['nombre' => 'Pañales etapa 3']);
    ($this->codigo)('7702123456780', ['producto_id' => $panal->id]);

    $fila = ($this->fila)(($this->analizar)('7702123456780;20077715-1;Pañales;;3000;
'), 2);

    expect($fila->accion)->toBe(AccionDeFila::Error)->and($fila->errores['codigo_barras'])->toContain('Pañales etapa 3')->toContain('ACETAMINOFEN');
});

it('un CUM que no está en el maestro es un error que dice qué hacer', function () {
    $fila = ($this->fila)(($this->analizar)(";99999999-9;Nuevo;;3000;\n"), 2);

    expect($fila->accion)->toBe(AccionDeFila::Error)->and($fila->errores['cum'])->toContain('referencia local');
});

it('un nombre que se parece a un medicamento va a revisión, aunque la categoría diga otra cosa; nunca se crea', function (string $categoria) {
    $importacion = ($this->analizar)(";;Acetaminofen 500 caja;;3000;{$categoria}\n", $this->panales->id);

    $fila = ($this->fila)($importacion, 2);
    expect($fila->accion)->toBe(AccionDeFila::Revisar)
        ->and(array_column($fila->parecidos, 'cum'))->toContain('20077715-1');
})->with(['Medicamentos', 'Pañales', '']);

it('un nombre que no se parece a ningún medicamento se crea en su categoría; sin categoría, es un error', function () {
    $importacion = ($this->analizar)(";;Pañales etapa 3;Winny;45900;Pañales\n;;Toallas húmedas;;8900;\n");

    expect(($this->fila)($importacion, 2))->accion->toBe(AccionDeFila::Crear)->categoria_id->toBe($this->panales->id)
        ->and(($this->fila)($importacion, 3)->errores['categoria'])->toContain('Falta la categoría');
});

it('un no farmacéutico con el mismo nombre, marca y presentación es un duplicado; con otra presentación, otro producto', function () {
    $existente = Producto::factory()->create(['nombre' => 'Pañales etapa 3', 'marca' => 'Winny', 'presentacion' => null, 'precio' => '45900.00']);

    $importacion = ($this->analizar)(";;PAÑALES ETAPA 3;winny;45900;Pañales\n;;Pañales etapa 3;Pequeñín;45900;Pañales\n");

    expect(($this->fila)($importacion, 2))->accion->toBe(AccionDeFila::SinCambios)->producto_id->toBe($existente->id)
        ->and(($this->fila)($importacion, 3)->accion)->toBe(AccionDeFila::Crear);
});

it('un no farmacéutico con otra presentación es otro producto, aunque el nombre y la marca sean iguales', function () {
    Producto::factory()->create(['nombre' => 'Pañales etapa 3', 'marca' => 'Winny', 'presentacion' => 'Paquete x 30']);

    expect(($this->fila)(($this->analizar)(';;Pañales etapa 3;Winny;45900;Pañales
'), 2)->accion)->toBe(AccionDeFila::Crear);
});

it('un precio por encima del máximo regulado es un error de R05, al activar y al actualizar', function () {
    $importacion = ($this->analizar)(";19912345-2;Ibuprofeno;;6000;\n");
    Producto::factory()->deMaestro($this->ibuprofeno)->create(['precio' => '4000.00']);
    $existente = ($this->analizar)(";19912345-2;Ibuprofeno;;6000;\n");

    expect(($this->fila)($importacion, 2)->errores['precio'])->toContain('precio máximo regulado')->toContain('$ 5.000')
        ->and(($this->fila)($existente, 2)->accion)->toBe(AccionDeFila::Error);
});

it('dos filas del mismo producto: la segunda es un error que dice cuál fue la primera', function () {
    $importacion = ($this->analizar)(";20077715-1;Dolex;;3000;\n;20077715-1;Dolex forte;;3100;\n;;Pañales;;45900;Pañales\n;;pañales;;46000;Pañales\n");

    expect(($this->fila)($importacion, 3)->errores['fila'])->toContain('fila 2')
        ->and(($this->fila)($importacion, 5)->errores['fila'])->toContain('fila 4');
});

it('el resumen dice cuántas filas hacen cada cosa y cuántos precios suben y bajan', function () {
    Producto::factory()->deMaestro($this->acetaminofen)->create(['precio' => '2500.00']);
    Producto::factory()->create(['nombre' => 'Toallas', 'marca' => null, 'presentacion' => null, 'precio' => '9000.00']);

    $importacion = ($this->analizar)(";20077715-1;Dolex;;3000;\n;;Toallas;;8000;\n;;Pañales;;45900;Pañales\n;;;;;\n;;Sin precio;;;Pañales\n");
    $resumen = app(AnalisisDeLista::class)->resumen($importacion->id);

    expect($resumen['porAccion'])->toMatchArray(['actualizar' => 2, 'crear' => 1, 'error' => 1])
        ->and($resumen['suben'])->toBe(1)->and($resumen['bajan'])->toBe(1);
});

it('otra droguería no cuenta: sus productos y códigos no son duplicados de los míos', function () {
    $otra = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($otra);
    $suyo = Producto::factory()->deDrogueria($otra)->create(['nombre' => 'Pañales etapa 3', 'marca' => null, 'presentacion' => null]);
    (new CodigoBarras)->forceFill(['codigo' => '07702123456780', 'producto_id' => $suyo->id, 'asociado_por' => User::factory()->deDrogueria($otra)->create()->id])->save();
    enDrogueria($this->drogueria);

    $importacion = ($this->analizar)("7702123456780;;Pañales etapa 3;;45900;Pañales\n");

    expect(($this->fila)($importacion, 2)->accion)->toBe(AccionDeFila::Crear);
});

// --- Decidir ---------------------------------------------------------------------

it('una fila en revisión se resuelve como uno de los medicamentos parecidos, y solo uno de esos', function () {
    $importacion = ($this->analizar)(";;Acetaminofen 500 caja;;3000;\n");
    $fila = ($this->fila)($importacion, 2);
    $resolver = fn (string $decision, ?int $maestro) => app(ResolverFilaEnRevision::class)->handle($importacion->id, $fila->id, $decision, $maestro, $this->administrador->id);

    expect(fn () => $resolver('maestro', $this->ibuprofeno->id))->toThrow(ListaRechazada::class, 'uno de los medicamentos que se muestran');

    $resuelta = $resolver('maestro', $this->acetaminofen->id);
    expect($resuelta->accion)->toBe(AccionDeFila::Activar)->and($resuelta->catalogo_maestro_id)->toBe($this->acetaminofen->id)
        ->and(fn () => $resolver('omitir', null))->toThrow(ListaRechazada::class, 'ya no está para revisar');
});

it('elegir un medicamento que otra fila ya trae es un error, no dos filas del mismo producto', function () {
    $importacion = ($this->analizar)(";20077715-1;Dolex;;3000;\n;;Acetaminofen 500 caja;;3000;\n");
    $fila = ($this->fila)($importacion, 3);

    $resuelta = app(ResolverFilaEnRevision::class)->handle($importacion->id, $fila->id, 'maestro', $this->acetaminofen->id, $this->administrador->id);

    expect($resuelta->accion)->toBe(AccionDeFila::Error)->and($resuelta->errores['fila'])->toContain('fila 2');
});

it('«no es ninguno» la deja para crear, con sus parecidos para confirmarlos al importar; sin categoría no se puede', function () {
    $conCategoria = ($this->analizar)(";;Acetaminofen 500 caja;;3000;\n", $this->panales->id);
    $sinCategoria = ($this->analizar)(";;Acetaminofen 500 caja;;3000;\n");
    $resolver = fn (Importacion $i) => app(ResolverFilaEnRevision::class)->handle($i->id, ($this->fila)($i, 2)->id, 'no_es_medicamento', null, $this->administrador->id);

    $resuelta = $resolver($conCategoria);
    expect($resuelta->accion)->toBe(AccionDeFila::Crear)->and($resuelta->parecidos)->not->toBeEmpty()
        ->and(fn () => $resolver($sinCategoria))->toThrow(ListaRechazada::class, 'hace falta su categoría');
});

it('omitir una fila la deja fuera de la importación', function () {
    $importacion = ($this->analizar)(";;Acetaminofen 500 caja;;3000;\n");

    $resuelta = app(ResolverFilaEnRevision::class)->handle($importacion->id, ($this->fila)($importacion, 2)->id, 'omitir', null, $this->administrador->id);

    expect($resuelta->accion)->toBe(AccionDeFila::Omitida);
});

it('qué hacer con los duplicados se decide para toda la lista analizada', function () {
    $importacion = ($this->analizar)(";;Pañales;;45900;Pañales\n");

    app(DecidirDuplicados::class)->handle($importacion->id, DecisionDuplicados::Ignorar, $this->administrador->id);
    expect($importacion->fresh()->duplicados)->toBe('ignorar');

    app(CancelarImportacion::class)->handle($importacion->id, $this->administrador->id);
    expect(fn () => app(DecidirDuplicados::class)->handle($importacion->id, DecisionDuplicados::ActualizarPrecio, $this->administrador->id))
        ->toThrow(ListaRechazada::class);
});

it('el vendedor no analiza, no resuelve filas ni decide los duplicados', function () {
    $importacion = ($this->analizar)(";;Acetaminofen 500 caja;;3000;\n");
    $fila = ($this->fila)($importacion, 2);

    expect(fn () => app(AnalizarLista::class)->handle($importacion->id, $this->vendedor->id))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ResolverFilaEnRevision::class)->handle($importacion->id, $fila->id, 'omitir', null, $this->vendedor->id))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DecidirDuplicados::class)->handle($importacion->id, DecisionDuplicados::Ignorar, $this->vendedor->id))->toThrow(AuthorizationException::class);
});

// --- El análisis y los cambios de la lista ---------------------------------------------

it('cambiar el mapeo de una lista analizada la devuelve a borrador y borra el análisis', function () {
    $importacion = ($this->analizar)(";;Pañales;;45900;Pañales\n");

    app(MapearLista::class)->handle($importacion->id, 'CSV', 1, ['nombre' => 2, 'precio' => 4], $this->panales->id, $this->administrador->id);

    expect($importacion->fresh()->estado)->toBe(EstadoImportacion::Borrador)
        ->and(ImportacionFila::query()->where('importacion_id', $importacion->id)->count())->toBe(0);
});

it('volver a analizar una lista ya analizada empieza de cero, sin duplicar filas', function () {
    $importacion = ($this->analizar)(';;Pañales;;45900;Pañales
;;Toallas;;8900;Pañales
');

    $otra = app(AnalizarLista::class)->handle($importacion->id, $this->administrador->id)->fresh();

    expect($otra->estado)->toBe(EstadoImportacion::Analizada)->and($otra->filas_analizadas)->toBe(2)
        ->and(ImportacionFila::query()->where('importacion_id', $importacion->id)->count())->toBe(2);
});

it('un análisis que encuentra la lista cancelada no guarda nada', function () {
    $importacion = ($this->analizar)(";;Pañales;;45900;Pañales\n");
    $importacion->forceFill(['estado' => EstadoImportacion::Analizando])->save();
    ImportacionFila::query()->where('importacion_id', $importacion->id)->delete();
    app(CancelarImportacion::class)->handle($importacion->id, $this->administrador->id);

    (new AnalizarListaJob($importacion->id, $this->drogueria->id, $importacion->analisis))->handle(app(DrogueriaActual::class), app(ListasSubidas::class), app(LectorDeListas::class), app(ClasificadorDeFilas::class));

    expect(ImportacionFila::query()->where('importacion_id', $importacion->id)->count())->toBe(0)
        ->and($importacion->fresh()->estado)->toBe(EstadoImportacion::Cancelada);
});

it('si el archivo no se puede leer, la lista queda fallida con el motivo para la persona', function () {
    $ruta = tempnam(sys_get_temp_dir(), 'lista');
    file_put_contents($ruta, "Descripción;Precio de venta\nPañales;45900\n");
    $importacion = app(SubirLista::class)->handle($ruta, 'lista.csv', $this->administrador->id);
    app(MapearLista::class)->handle($importacion->id, 'CSV', 1, ['nombre' => 0, 'precio' => 1], $this->panales->id, $this->administrador->id);
    Storage::disk('local')->put($importacion->archivo_ruta, str_repeat("Pañales;1\n", 6000));

    app(AnalizarLista::class)->handle($importacion->id, $this->administrador->id);

    expect($importacion->fresh())->estado->toBe(EstadoImportacion::Fallida)->error_analisis->toContain('5.000 filas');
});

it('no se analiza una lista sin el mapeo guardado', function () {
    $ruta = tempnam(sys_get_temp_dir(), 'lista');
    file_put_contents($ruta, "Descripción;Precio de venta\nPañales;45900\n");
    $importacion = app(SubirLista::class)->handle($ruta, 'lista.csv', $this->administrador->id);

    expect(fn () => app(AnalizarLista::class)->handle($importacion->id, $this->administrador->id))->toThrow(ListaRechazada::class, 'Primero diga');
});

// --- La pantalla ---------------------------------------------------------------------

it('desde la pantalla: analiza, muestra el resumen, la decisión de los duplicados y las filas para revisar', function () {
    Producto::factory()->create(['nombre' => 'Toallas', 'marca' => null, 'presentacion' => null, 'precio' => '9000.00']);
    $archivo = UploadedFile::fake()->createWithContent('lista.csv', "Descripción;Precio de venta;Categoría\nToallas;8000;Pañales\nAcetaminofen 500 caja;3000;Pañales\nPañales;45900;Pañales\n");

    $pantalla = Livewire::actingAs($this->administrador)->test(ImportarLista::class)
        ->set('archivo', $archivo)
        ->call('verVistaPrevia')
        ->call('analizar')
        ->assertHasNoErrors()
        ->assertSee('Ya existe: cambia el precio')
        ->assertSee('0 suben y 1 baja')
        ->assertSee('Para revisar: podrían ser medicamentos')
        ->assertSee('ACETAMINOFEN 500 MG TABLETAS');

    $importacion = Importacion::query()->sole();
    $fila = ($this->fila)($importacion, 3);
    $pantalla->set('duplicados', 'ignorar')
        ->set("eleccion.{$fila->id}", (string) $this->acetaminofen->id)
        ->call('resolver', $fila->id, 'maestro')
        ->assertHasNoErrors()
        ->assertDontSee('Para revisar: podrían ser');

    expect($importacion->fresh()->duplicados)->toBe('ignorar')
        ->and($fila->fresh()->accion)->toBe(AccionDeFila::Activar);
});

// --- Lo que encontró la revisión con contexto limpio ------------------------------------

it('un nombre abreviado, con una dosis o con una forma farmacéutica va a revisión, nunca se crea', function (string $nombre, string $motivo) {
    $fila = ($this->fila)(($this->analizar)(";;{$nombre};;3000;\n", $this->panales->id), 2);

    expect($fila->accion)->toBe(AccionDeFila::Revisar)->and($fila->motivo)->toContain($motivo);
})->with([
    'el comienzo de un nombre del maestro' => ['ACETAMINOF X 100', 'comienzo'],
    'el comienzo, en inglés' => ['Ibuprofen caja', 'comienzo'],
    'una dosis pegada' => ['Vitamina C 500mg', 'dosis'],
    'una dosis por mililitro' => ['Hierro 5 mg/ml', 'dosis'],
    'una forma abreviada' => ['Complejo B X 30 TAB', 'forma farmacéutica'],
    'un jarabe' => ['Miel de abejas JBE', 'forma farmacéutica'],
]);

it('lo que no tiene nada de medicamento se sigue creando: mililitros, etapas y nombres comunes', function (string $nombre) {
    expect(($this->fila)(($this->analizar)(";;{$nombre};;3000;\n", $this->panales->id), 2)->accion)->toBe(AccionDeFila::Crear);
})->with(['Shampoo infantil 400 ml', 'Pañales etapa 3 x 30', 'Toallas húmedas']);

it('una fila que la lista llama medicamento y el maestro no reconoce va a revisión con la categoría por defecto, no a error', function () {
    $fila = ($this->fila)(($this->analizar)(";;Pañitos húmedos;;3000;Medicamentos\n", $this->panales->id), 2);

    expect($fila->accion)->toBe(AccionDeFila::Revisar)->and($fila->categoria_id)->toBe($this->panales->id)
        ->and($fila->motivo)->toContain('La lista dice que es un medicamento');
    $resuelta = app(ResolverFilaEnRevision::class)->handle($fila->importacion_id, $fila->id, 'no_es_medicamento', null, $this->administrador->id);
    expect($resuelta->accion)->toBe(AccionDeFila::Crear);
});

it('«es otro medicamento» acepta el CUM de cualquiera del maestro, también uno que no estaba entre los parecidos', function () {
    $importacion = ($this->analizar)(";;Acetaminofen MK x 100;;3000;\n");
    $fila = ($this->fila)($importacion, 2);
    expect(array_column($fila->parecidos, 'id'))->not->toContain($this->ibuprofeno->id);

    $resuelta = app(ResolverFilaEnRevision::class)->handle($importacion->id, $fila->id, 'cum', ' 019912345-02 ', $this->administrador->id);

    expect($resuelta->accion)->toBe(AccionDeFila::Activar)->and($resuelta->catalogo_maestro_id)->toBe($this->ibuprofeno->id)
        ->and(fn () => app(ResolverFilaEnRevision::class)->handle($importacion->id, $fila->id, 'cum', '1-1', $this->administrador->id))
        ->toThrow(ListaRechazada::class);
});

it('un CUM que no está, o mal escrito, al resolver es un error que se explica', function () {
    $importacion = ($this->analizar)(";;Acetaminofen 500;;3000;\n");
    $fila = ($this->fila)($importacion, 2);
    $resolver = fn (string $cum) => app(ResolverFilaEnRevision::class)->handle($importacion->id, $fila->id, 'cum', $cum, $this->administrador->id);

    expect(fn () => $resolver('99999999-9'))->toThrow(ListaRechazada::class, 'no está en el maestro')
        ->and(fn () => $resolver('abc'))->toThrow(ListaRechazada::class, 'expediente-consecutivo');
});

it('resolver una fila deja quién y cuándo, y mantiene viva la lista para la limpieza diaria', function () {
    $importacion = ($this->analizar)(";;Acetaminofen 500;;3000;\n");
    Importacion::query()->whereKey($importacion->id)->update(['updated_at' => now()->subHours(30)]);

    $resuelta = app(ResolverFilaEnRevision::class)->handle($importacion->id, ($this->fila)($importacion, 2)->id, 'omitir', null, $this->administrador->id);
    $this->artisan('catalogo:limpiar-importaciones')->assertSuccessful();

    expect($resuelta->resuelto_por)->toBe($this->administrador->id)->and($resuelta->resuelto_at)->not->toBeNull()
        ->and($importacion->fresh()->estado)->toBe(EstadoImportacion::Analizada);
});

describe('referencias locales', function () {
    beforeEach(function () {
        $this->regente = User::factory()->deDrogueria($this->drogueria)->create();
        PersonalSanitario::factory()->for($this->regente, 'usuario')->create();
        $this->regente->assignRole(RolBase::DirectorTecnico->value);
        $this->local = app(CrearReferenciaLocal::class)->handle(new DatosReferenciaLocal(
            nombreComercial: 'DOLORFIN 500 MG', principioActivo: 'ACETAMINOFEN', concentracion: '500 mg', formaFarmaceutica: 'TABLETA',
            viaAdministracion: 'ORAL', presentacionComercial: 'CAJA X 30', titular: 'LABORATORIO NUEVO S.A.S', registroSanitario: 'INVIMA 2026M-0099999',
            venceRegistro: '2031-01-10', cumInvima: '30011111-1', condicion: CondicionVenta::VentaLibre, requiereCadenaFrio: false, precioMaximo: null, motivo: null,
        ), $this->regente->id, new DateTimeImmutable('now'));
    });

    it('el CUM de una referencia local la encuentra: su CUM real está en cum_invima', function () {
        $fila = ($this->fila)(($this->analizar)(";30011111-1;Dolorfin;;3000;\n"), 2);

        expect($fila->accion)->toBe(AccionDeFila::Activar)->and($fila->catalogo_maestro_id)->toBe($this->local->id);
    });

    it('si el INVIMA ya trae el CUM de una referencia local, es un error hasta que el regente la fusione', function () {
        CatalogoMaestro::factory()->condicion(CondicionVenta::VentaLibre)->create(['cum' => '30011111-1', 'nombre_comercial' => 'DOLORFIN INVIMA']);

        $fila = ($this->fila)(($this->analizar)(";30011111-1;Dolorfin;;3000;\n"), 2);

        expect($fila->accion)->toBe(AccionDeFila::Error)->and($fila->errores['cum'])->toContain('fusionarla');
    });

    it('una referencia local por fusionar es un error también si la trae su código de barras', function () {
        $invima = CatalogoMaestro::factory()->condicion(CondicionVenta::VentaLibre)->create(['cum' => '30011111-9', 'nombre_comercial' => 'DOLORFIN INVIMA']);
        $this->local->forceFill(['fusion_propuesta_con' => $invima->id])->save();
        ($this->codigo)('7702123456797', ['catalogo_maestro_id' => $this->local->id]);

        $fila = ($this->fila)(($this->analizar)("7702123456797;;Dolorfin;;3000;\n"), 2);

        expect($fila->accion)->toBe(AccionDeFila::Error)->and($fila->errores['fila'])->toContain('fusionarla');
    });
});

// --- El análisis por tramos y sus carreras -------------------------------------------------

it('una lista de más de mil filas se analiza en varios jobs y reconoce las repetidas entre tramos', function () {
    $filas = '';
    for ($i = 1; $i <= AnalizarListaJob::FILAS_POR_JOB + 150; $i++) {
        $filas .= ";;Producto de aseo número {$i};;1000;Pañales\n";
    }
    $filas .= ";;Producto de aseo número 7;;1200;Pañales\n";

    $importacion = ($this->analizar)($filas);
    $ultima = ($this->fila)($importacion, AnalizarListaJob::FILAS_POR_JOB + 150 + 2);

    expect($importacion->estado)->toBe(EstadoImportacion::Analizada)
        ->and($importacion->filas_analizadas)->toBe(AnalizarListaJob::FILAS_POR_JOB + 151)
        ->and(ImportacionFila::query()->where('importacion_id', $importacion->id)->count())->toBe(AnalizarListaJob::FILAS_POR_JOB + 151)
        ->and($ultima->errores['fila'])->toContain('fila 8');
});

it('si la lista se cancela a mitad del análisis, el siguiente tramo no se guarda', function () {
    $filas = '';
    for ($i = 1; $i <= 450; $i++) {
        $filas .= ";;Producto de aseo número {$i};;1000;Pañales\n";
    }
    // Apenas se guarda el primer tramo, alguien cancela la lista (en la misma conexión, como si esperara su turno).
    $cancelada = false;
    DB::listen(function ($consulta) use (&$cancelada): void {
        if (! $cancelada && str_starts_with($consulta->sql, 'insert into `importacion_filas`')) {
            $cancelada = true;
            DB::table('importaciones')->update(['estado' => 'cancelada']);
        }
    });

    $importacion = ($this->analizar)($filas);

    expect($importacion->estado)->toBe(EstadoImportacion::Cancelada)
        ->and(ImportacionFila::query()->where('importacion_id', $importacion->id)->count())->toBe(200);
});

it('un job de un análisis anterior no guarda nada', function () {
    $importacion = ($this->analizar)(";;Pañales;;45900;Pañales\n");
    $importacion->forceFill(['estado' => EstadoImportacion::Analizando, 'analisis' => $importacion->analisis + 1])->save();
    ImportacionFila::query()->where('importacion_id', $importacion->id)->delete();

    (new AnalizarListaJob($importacion->id, $this->drogueria->id, $importacion->analisis - 1))->handle(app(DrogueriaActual::class), app(ListasSubidas::class), app(LectorDeListas::class), app(ClasificadorDeFilas::class));

    expect(ImportacionFila::query()->where('importacion_id', $importacion->id)->count())->toBe(0)
        ->and($importacion->fresh()->estado)->toBe(EstadoImportacion::Analizando);
});

it('un análisis que no avanza hace diez minutos se puede volver a lanzar; uno que avanza, no', function () {
    $importacion = ($this->analizar)(";;Pañales;;45900;Pañales\n");
    $importacion->forceFill(['estado' => EstadoImportacion::Analizando])->save();

    expect(fn () => app(AnalizarLista::class)->handle($importacion->id, $this->administrador->id))->toThrow(ListaRechazada::class, 'ya se está analizando');

    Importacion::query()->whereKey($importacion->id)->update(['updated_at' => now()->subMinutes(11)]);
    expect(app(AnalizarLista::class)->handle($importacion->id, $this->administrador->id)->fresh()->estado)->toBe(EstadoImportacion::Analizada);
});

it('si el job falla, la lista queda fallida con un mensaje para la persona y sin el texto del error', function () {
    $importacion = ($this->analizar)(";;Pañales;;45900;Pañales\n");
    $importacion->forceFill(['estado' => EstadoImportacion::Analizando])->save();

    (new AnalizarListaJob($importacion->id, $this->drogueria->id, $importacion->analisis))->failed(new RuntimeException('SQLSTATE secreto'));

    expect($importacion->fresh())->estado->toBe(EstadoImportacion::Fallida)
        ->error_analisis->toContain('error del sistema')->not->toContain('secreto');
});

it('cancelar una lista analizada borra su análisis', function () {
    $importacion = ($this->analizar)(";;Pañales;;45900;Pañales\n");

    app(CancelarImportacion::class)->handle($importacion->id, $this->administrador->id);

    expect(ImportacionFila::query()->where('importacion_id', $importacion->id)->count())->toBe(0);
});

it('la limpieza diaria cancela también las listas analizadas, fallidas o detenidas de más de un día', function (EstadoImportacion $estado) {
    $importacion = ($this->analizar)(";;Pañales;;45900;Pañales\n");
    Importacion::query()->whereKey($importacion->id)->update(['estado' => $estado->value, 'updated_at' => now()->subHours(25)]);

    $this->artisan('catalogo:limpiar-importaciones')->assertSuccessful();

    expect($importacion->fresh()->estado)->toBe(EstadoImportacion::Cancelada);
})->with([EstadoImportacion::Analizada, EstadoImportacion::Fallida, EstadoImportacion::Analizando]);

it('volver a mapear una lista que otra pestaña está analizando no la devuelve a borrador', function () {
    $importacion = ($this->analizar)(";;Pañales;;45900;Pañales\n");
    $importacion->forceFill(['estado' => EstadoImportacion::Analizando])->save();

    expect(fn () => app(MapearLista::class)->handle($importacion->id, 'CSV', 1, ['nombre' => 2, 'precio' => 4], null, $this->administrador->id))
        ->toThrow(ListaRechazada::class);
    expect($importacion->fresh()->estado)->toBe(EstadoImportacion::Analizando);
});

it('si otra pestaña lanza el análisis entre la lectura y el bloqueo, volver a mapear no la devuelve a borrador', function () {
    $importacion = ($this->analizar)(';;Pañales;;45900;Pañales
');
    $otraPestana = false;
    DB::listen(function ($consulta) use (&$otraPestana, $importacion): void {
        if (! $otraPestana && str_starts_with($consulta->sql, 'select * from `importaciones`') && ! str_contains($consulta->sql, 'for update')) {
            $otraPestana = true;
            DB::table('importaciones')->where('id', $importacion->id)->update(['estado' => 'analizando']);
        }
    });

    expect(fn () => app(MapearLista::class)->handle($importacion->id, 'CSV', 1, ['nombre' => 2, 'precio' => 4], null, $this->administrador->id))
        ->toThrow(ListaRechazada::class, 'cambió mientras tanto');
    expect($importacion->fresh()->estado)->toBe(EstadoImportacion::Analizando);
});

// --- La pantalla retoma la lista desde la URL ---------------------------------------------

it('desde la pantalla: la URL trae la lista y se retoma con su mapeo; la de otra droguería no', function () {
    $importacion = ($this->analizar)(";;Pañales;;45900;Pañales\n");

    Livewire::withQueryParams(['lista' => $importacion->id])->actingAs($this->administrador)->test(ImportarLista::class)
        ->assertSet('importacionId', $importacion->id)
        ->assertSet('mapeo', ['codigo_barras' => '0', 'cum' => '1', 'nombre' => '2', 'marca' => '3', 'precio' => '4', 'categoria' => '5'])
        ->assertSee('Las 1 filas con datos de la lista');

    $otra = enDrogueria(Drogueria::factory()->create(['activa' => true]));
    $otroAdministrador = User::factory()->deDrogueria($otra)->create();
    $otroAdministrador->assignRole(RolBase::Administrador->value);
    Livewire::withQueryParams(['lista' => $importacion->id])->actingAs($otroAdministrador)->test(ImportarLista::class)
        ->assertSet('importacionId', null)
        ->assertSee('Archivo de la lista');
});
