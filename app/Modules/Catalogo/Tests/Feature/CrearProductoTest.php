<?php

use App\Modules\Catalogo\Actions\CrearProductoNoFarmaceutico;
use App\Modules\Catalogo\Data\NuevoProductoNoFarmaceutico;
use App\Modules\Catalogo\Database\Seeders\CategoriasInicialesSeeder;
use App\Modules\Catalogo\Exceptions\ProductoRechazado;
use App\Modules\Catalogo\Livewire\CrearProducto as PantallaCrear;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * El administrador crea un producto no farmacéutico (HU-04.2).
 */

beforeEach(function () {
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

    $this->acetaminofen = CatalogoMaestro::factory()->create([
        'nombre_comercial' => 'ACETAMINOFEN 500 MG TABLETAS', 'principio_activo' => 'ACETAMINOFEN', 'concentracion' => '500 mg',
    ]);

    $this->crear = fn (string $nombre = 'Pañales etapa 3', ?string $marca = null, array $cambios = [], ?int $userId = null, array $confirmados = []) => app(CrearProductoNoFarmaceutico::class)->handle(
        new NuevoProductoNoFarmaceutico(...[
            'nombre' => $nombre, 'marca' => $marca, 'presentacion' => 'Paquete x 30',
            'categoriaId' => $this->panales->id, 'precio' => '45900', 'permiteDomicilio' => true, ...$cambios,
        ]),
        $userId ?? $this->administrador->id,
        $confirmados,
    );

    /** Los CUM de los parecidos con los que se detiene, o [] si crea. */
    $this->parecidosDe = function (string $nombre, ?string $marca = null, array $cambios = []): array {
        try {
            ($this->crear)($nombre, $marca, $cambios);

            return [];
        } catch (ProductoRechazado $rechazo) {
            return array_column($rechazo->parecidos, 'cum');
        }
    };
});

it('crea el producto sin maestro, sin publicar, con quién lo creó, y lo deja en la bitácora', function () {
    $producto = ($this->crear)('  Pañales   etapa 3 ', 'Winny', ['permiteDomicilio' => false]);

    expect($producto->catalogo_maestro_id)->toBeNull()
        ->and($producto->esMedicamento())->toBeFalse()
        ->and($producto->nombre)->toBe('Pañales etapa 3')
        ->and($producto->marca)->toBe('Winny')
        ->and($producto->presentacion)->toBe('Paquete x 30')
        ->and($producto->slug)->toBe('panales-etapa-3-winny')
        ->and($producto->categoria_id)->toBe($this->panales->id)
        ->and($producto->precio)->toBe('45900.00')
        ->and($producto->permite_domicilio)->toBeFalse()
        ->and($producto->publicado)->toBeFalse()
        ->and($producto->destacable)->toBeFalse()
        ->and($producto->created_by)->toBe($this->administrador->id)
        ->and($producto->drogueria_id)->toBe($this->drogueria->id)
        ->and(RegistroAuditoria::query()->where('accion', 'producto.creado')->sole()->despues_json)->toEqual([
            'nombre' => 'Pañales etapa 3', 'marca' => 'Winny', 'presentacion' => 'Paquete x 30', 'slug' => 'panales-etapa-3-winny',
            'categoria_id' => $this->panales->id, 'precio' => '45900.00', 'permite_domicilio' => false,
        ]);
});

it('la marca y la presentación vacías quedan en nulo', function () {
    $producto = ($this->crear)('Pañales etapa 3', '   ', ['presentacion' => '']);

    expect($producto->marca)->toBeNull()->and($producto->presentacion)->toBeNull()->and($producto->slug)->toBe('panales-etapa-3');
});

// --- El slug (doc 07 #14) ---------------------------------------------------

it('un producto borrado no le quita el slug a uno nuevo con el mismo nombre', function () {
    $borrado = ($this->crear)();
    $borrado->delete();

    $nuevo = ($this->crear)();

    expect($borrado->slug)->toBe('panales-etapa-3')
        ->and($nuevo->slug)->toBe('panales-etapa-3')
        ->and($nuevo->id)->not->toBe($borrado->id);
});

it('dos vigentes con el mismo nombre se numeran', function () {
    expect(($this->crear)()->slug)->toBe('panales-etapa-3')
        ->and(($this->crear)()->slug)->toBe('panales-etapa-3-2')
        ->and(($this->crear)()->slug)->toBe('panales-etapa-3-3');
});

it('la base no admite dos vigentes con el mismo slug, y sí uno borrado y uno vigente', function () {
    $producto = ($this->crear)();
    $fila = collect(DB::table('productos')->where('id', $producto->id)->first())->except(['id', 'slug_vigente'])->all();

    expect(fn () => DB::table('productos')->insert($fila))->toThrow(QueryException::class, 'productos_slug_vigente_unico');

    DB::table('productos')->insert([...$fila, 'deleted_at' => now()]);
    expect(Producto::withTrashed()->where('slug', 'panales-etapa-3')->count())->toBe(2);
});

// Que dos a la vez se numeren se prueba con procesos reales en
// tests/Concurrencia/CreacionConcurrenteTest.php: aquí, dentro de la
// transacción de la prueba, el reintento no vería el commit del otro.

it('si el slug sigue chocando, se rinde al quinto intento y no deja nada', function () {
    $intentos = 0;
    DB::beforeExecuting(function (string $sql) use (&$intentos) {
        static $dentro = false;
        if (! $dentro && str_starts_with($sql, 'insert into `productos`') && str_contains($sql, '`slug`')) {
            $dentro = true;
            $intentos++;
            DB::table('productos')->insert(['drogueria_id' => $this->drogueria->id, 'nombre' => 'x', 'slug' => 'panales-etapa-3', 'categoria_id' => $this->panales->id, 'precio' => '1.00', 'created_by' => $this->administrador->id]);
            $dentro = false;
        }
    });

    expect(fn () => ($this->crear)())->toThrow(UniqueConstraintViolationException::class);
    expect($intentos)->toBe(5)->and(Producto::count())->toBe(0)->and(RegistroAuditoria::query()->where('accion', 'producto.creado')->count())->toBe(0);
});

it('la base exige quién creó el producto (created_by)', function () {
    $producto = ($this->crear)();
    $fila = collect(DB::table('productos')->where('id', $producto->id)->first())->except(['id', 'slug_vigente'])->all();

    expect(fn () => DB::table('productos')->insert([...$fila, 'slug' => 'otro', 'created_by' => null]))->toThrow(QueryException::class, 'created_by');
});

// --- Que no sea un medicamento disfrazado ------------------------------------

it('si el nombre se parece a un medicamento del maestro, se detiene y los muestra', function () {
    try {
        ($this->crear)('Acetaminofen 500');
        $this->fail('Debió detenerse.');
    } catch (ProductoRechazado $rechazo) {
        expect($rechazo->campo)->toBe('nombre')
            ->and($rechazo->parecidos)->toBe([['cum' => $this->acetaminofen->cum, 'nombre' => 'ACETAMINOFEN 500 MG TABLETAS', 'principio_activo' => 'ACETAMINOFEN']]);
    }

    expect(Producto::count())->toBe(0);
});

it('basta una palabra del medicamento: otras palabras que no están en el maestro no apagan el aviso', function () {
    expect(($this->parecidosDe)('Acetaminofen 500 caja grande'))->toBe([$this->acetaminofen->cum])
        ->and(($this->parecidosDe)('Pastillas acetaminofén para la casa'))->toBe([$this->acetaminofen->cum]);
});

it('mira también la marca y la presentación, y el principio activo además del nombre comercial', function () {
    $dolex = CatalogoMaestro::factory()->create(['nombre_comercial' => 'DOLEX FORTE', 'principio_activo' => 'ACETAMINOFEN + CAFEINA']);

    expect(($this->parecidosDe)('Tabletas x 100', 'Dolex'))->toBe([$dolex->cum])
        ->and(($this->parecidosDe)('Surtido', null, ['presentacion' => 'Caja de dolex']))->toBe([$dolex->cum])
        ->and(($this->parecidosDe)('Cafeina en polvo'))->toBe([$dolex->cum]);
});

it('no avisa por formas, sabores, empaques ni palabras comunes, ni por el laboratorio', function () {
    CatalogoMaestro::factory()->create(['nombre_comercial' => 'AGUA ESTERIL PARA INYECCION', 'principio_activo' => 'AGUA']);
    CatalogoMaestro::factory()->create(['nombre_comercial' => 'CREMA NARANJA TRIPLE ACCION', 'principio_activo' => 'OXIDO DE ZINC', 'laboratorio' => 'Johnson & Johnson']);

    expect(($this->parecidosDe)('Agua sin gas Cristal', null, ['presentacion' => 'Botella 600 ml']))->toBe([])
        ->and(($this->parecidosDe)('Crema dental naranja triple acción', 'Johnson'))->toBe([]);
});

it('si el administrador confirma esos medicamentos, se crea y la bitácora guarda lo que se le mostró', function () {
    $producto = ($this->crear)('Acetaminofen 500', confirmados: [$this->acetaminofen->cum]);

    expect($producto->exists)->toBeTrue()
        ->and(RegistroAuditoria::query()->where('accion', 'producto.creado')->sole()->despues_json['confirmo_que_no_es_medicamento'])
        ->toBe([$this->acetaminofen->cum]);
});

it('una confirmación no sirve para otros medicamentos: vuelve a avisar', function () {
    $dolex = CatalogoMaestro::factory()->create(['nombre_comercial' => 'DOLEX GRIPA', 'principio_activo' => 'FENILEFRINA']);

    // Confirmó el acetaminofén, pero ahora escribió Dolex.
    expect(fn () => ($this->crear)('Dolex gripa', confirmados: [$this->acetaminofen->cum]))
        ->toThrow(ProductoRechazado::class, 'se parece a medicamentos');

    // Y confirmar solo uno de los parecidos tampoco basta.
    expect(fn () => ($this->crear)('Dolex acetaminofen', confirmados: [$dolex->cum]))
        ->toThrow(ProductoRechazado::class, 'se parece a medicamentos');

    expect(Producto::count())->toBe(0);
});

it('si no se parece a ningún medicamento, no pide confirmación ni la anota', function () {
    ($this->crear)('Pañales etapa 3');

    expect(RegistroAuditoria::query()->where('accion', 'producto.creado')->sole()->despues_json)->not->toHaveKey('confirmo_que_no_es_medicamento');
});

// --- Datos -------------------------------------------------------------------

it('rechaza una categoría que no sirve: la de medicamentos, una inactiva, una de otra droguería o ninguna', function () {
    $medicamentos = Categoria::factory()->create(['slug' => 'medicamentos', 'navegable' => false]);
    $inactiva = Categoria::factory()->create(['activa' => false]);
    $ajena = Categoria::factory()->deDrogueria(Drogueria::factory()->create())->create();

    foreach ([$medicamentos->id, $inactiva->id, $ajena->id, null, 999_999] as $categoriaId) {
        expect(fn () => ($this->crear)(cambios: ['categoriaId' => $categoriaId]))->toThrow(ProductoRechazado::class, 'Elige una de las categorías');
    }

    expect(Producto::count())->toBe(0);
});

it('rechaza nombre vacío o sin letras, textos muy largos y precios que no son pesos', function (array $cambios, string $campo) {
    try {
        ($this->crear)(...$cambios);
        $this->fail('Debió rechazarse.');
    } catch (ProductoRechazado $rechazo) {
        expect($rechazo->campo)->toBe($campo);
    }

    expect(Producto::count())->toBe(0);
})->with([
    'nombre vacío' => [['nombre' => '   '], 'nombre'],
    'nombre sin letras' => [['nombre' => '***'], 'nombre'],
    'nombre largo' => [['nombre' => str_repeat('a', 151)], 'nombre'],
    'marca larga' => [['marca' => str_repeat('a', 101)], 'marca'],
    'presentación larga' => [['cambios' => ['presentacion' => str_repeat('a', 151)]], 'presentacion'],
    'precio vacío' => [['cambios' => ['precio' => '']], 'precio'],
    'precio cero' => [['cambios' => ['precio' => '0']], 'precio'],
    'precio con miles' => [['cambios' => ['precio' => '45.900']], 'precio'],
]);

it('acepta los largos máximos y la coma decimal', function () {
    $producto = ($this->crear)(str_repeat('a', 150), str_repeat('b', 100), ['presentacion' => str_repeat('c', 150), 'precio' => '45900,50']);

    expect(mb_strlen($producto->nombre))->toBe(150)->and($producto->precio)->toBe('45900.50');
});

// --- Quién -------------------------------------------------------------------

it('solo el administrador crea productos: ni el vendedor, ni el regente, ni una cuenta desactivada', function () {
    $regente = User::factory()->deDrogueria($this->drogueria)->create();
    PersonalSanitario::factory()->for($regente, 'usuario')->create();
    $regente->assignRole(RolBase::DirectorTecnico->value);

    expect(fn () => ($this->crear)(userId: $this->vendedor->id))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->crear)(userId: $regente->id))->toThrow(AuthorizationException::class);

    $this->administrador->forceFill(['activo' => false])->save();
    expect(fn () => ($this->crear)())->toThrow(AuthorizationException::class);

    expect(Producto::count())->toBe(0);
});

// --- La pantalla -------------------------------------------------------------

it('desde la pantalla: crea el producto y limpia el formulario', function () {
    Livewire::actingAs($this->administrador)->test(PantallaCrear::class)
        ->set('nombre', 'Pañales etapa 3')->set('marca', 'Winny')->set('categoria', $this->panales->id)->set('precio', '45900')
        ->call('crear')
        ->assertHasNoErrors()
        ->assertSee('Creado: Pañales etapa 3, a $ 45.900. Queda sin publicar.')
        ->assertSet('nombre', '')->assertSet('precio', '');

    expect(Producto::sole()->slug)->toBe('panales-etapa-3-winny');
});

it('desde la pantalla: muestra los medicamentos parecidos y crea solo con la confirmación', function () {
    $pantalla = Livewire::actingAs($this->administrador)->test(PantallaCrear::class)
        ->set('nombre', 'Acetaminofen 500')->set('categoria', $this->panales->id)->set('precio', '3000')
        ->call('crear')
        ->assertHasErrors(['nombre'])
        ->assertSee('ACETAMINOFEN 500 MG TABLETAS')
        ->assertSee('Confirmo que este producto no es ninguno de estos medicamentos');

    expect(Producto::count())->toBe(0);

    $pantalla->set('noEsMedicamento', true)->call('crear')->assertHasNoErrors();
    expect(Producto::count())->toBe(1);
});

it('desde la pantalla: marcar la casilla y cambiar el nombre en el mismo envío no crea el otro producto', function () {
    // Sin acetaminofén: no estuvo en el primer aviso, así que no se le mostró.
    CatalogoMaestro::factory()->create(['nombre_comercial' => 'DOLEX FORTE', 'principio_activo' => 'FENILEFRINA']);

    // Como lo hace el navegador: wire:model sin .live manda el nombre nuevo y
    // la casilla juntos, con la acción.
    Livewire::actingAs($this->administrador)->test(PantallaCrear::class)
        ->set(['nombre' => 'Acetaminofen 500', 'categoria' => $this->panales->id, 'precio' => '3000'])
        ->call('crear')
        ->set(['nombre' => 'Dolex forte', 'noEsMedicamento' => true])
        ->call('crear')
        ->assertHasErrors(['nombre'])
        ->assertSee('DOLEX FORTE')
        ->assertSet('noEsMedicamento', false);

    expect(Producto::count())->toBe(0)
        ->and(RegistroAuditoria::query()->where('accion', 'producto.creado')->count())->toBe(0);
});

it('desde la pantalla: la casilla marcada desde el navegador sin aviso previo no confirma nada', function () {
    Livewire::actingAs($this->administrador)->test(PantallaCrear::class)
        ->set(['nombre' => 'Acetaminofen 500', 'categoria' => $this->panales->id, 'precio' => '3000', 'noEsMedicamento' => true])
        ->call('crear')
        ->assertHasErrors(['nombre']);

    expect(Producto::count())->toBe(0);
});

it('desde la pantalla: otro error no esconde el aviso ni la confirmación', function () {
    Livewire::actingAs($this->administrador)->test(PantallaCrear::class)
        ->set(['nombre' => 'Acetaminofen 500', 'categoria' => $this->panales->id, 'precio' => '3000'])
        ->call('crear')
        ->set(['noEsMedicamento' => true, 'precio' => '0'])
        ->call('crear')
        ->assertHasErrors(['precio'])
        ->assertSee('ACETAMINOFEN 500 MG TABLETAS')
        ->assertSet('noEsMedicamento', true)
        ->set('precio', '3000')
        ->call('crear')
        ->assertHasNoErrors();

    expect(Producto::count())->toBe(1);
});

it('desde la pantalla: el error queda asociado a su campo para un lector de pantalla', function () {
    Livewire::actingAs($this->administrador)->test(PantallaCrear::class)
        ->set(['nombre' => 'Pañales etapa 3', 'categoria' => $this->panales->id, 'precio' => '0'])
        ->call('crear')
        ->assertSeeHtml('aria-describedby="precio-ayuda precio-error"')
        ->assertSeeHtml('aria-invalid="true"')
        ->assertSeeHtml('id="precio-error"');
});

it('desde la pantalla: no hay forma de enlazar un maestro ni de publicar', function () {
    $pantalla = Livewire::actingAs($this->administrador)->test(PantallaCrear::class);

    foreach (['catalogo_maestro_id', 'maestro', 'publicado'] as $propiedad) {
        expect(fn () => $pantalla->set($propiedad, 1))->toThrow(PublicPropertyNotFoundException::class);
    }
});

it('desde la pantalla: la categoría de los medicamentos no se ofrece', function () {
    Categoria::factory()->create(['nombre' => 'Medicamentos', 'slug' => 'medicamentos', 'navegable' => false]);

    Livewire::actingAs($this->administrador)->test(PantallaCrear::class)
        ->assertSee('Pañales')
        ->assertDontSee('Medicamentos');
});

it('el administrador ve la pantalla; el vendedor recibe 403 y queda en la bitácora', function () {
    $this->actingAs($this->administrador)->get('/panel/productos/nuevo')->assertOk()->assertSee('Crear producto');

    $this->actingAs($this->vendedor)->get('/panel/productos/nuevo')->assertForbidden();
    expect(RegistroAuditoria::query()->where('accion', 'usuario.acceso_denegado')->sole()->user_id)->toBe($this->vendedor->id);
});

it('un vendedor no puede ni montar la pantalla', function () {
    Livewire::actingAs($this->vendedor)->test(PantallaCrear::class)->assertForbidden();
});

// --- Categorías iniciales ----------------------------------------------------

it('siembra las categorías iniciales en una droguería que no tiene, navegables y en orden, una sola vez', function () {
    $nueva = Drogueria::factory()->create(['activa' => true]);
    Drogueria::factory()->create(['activa' => false]);
    enDrogueria($nueva);
    Categoria::factory()->create(['slug' => 'medicamentos', 'navegable' => false]);

    (new CategoriasInicialesSeeder)->run();
    (new CategoriasInicialesSeeder)->run();

    enDrogueria($nueva);
    expect(Categoria::query()->where('slug', '!=', 'medicamentos')->orderBy('orden')->pluck('slug')->all())
        ->toBe(['panales', 'cuidado-del-bebe', 'aseo-personal', 'cosmeticos', 'bebidas', 'dispositivos-medicos'])
        ->and(Categoria::query()->where('slug', '!=', 'medicamentos')->where('navegable', false)->count())->toBe(0)
        // La inactiva no recibe nada.
        ->and(Categoria::withoutGlobalScopes()->count())->toBe(1 + 6 + 1);
});

it('no siembra en una droguería que ya tiene categorías propias: no devuelve las que el propietario quitó', function () {
    (new CategoriasInicialesSeeder)->run();

    enDrogueria($this->drogueria);
    expect(Categoria::query()->pluck('slug')->all())->toBe(['panales']);
});
