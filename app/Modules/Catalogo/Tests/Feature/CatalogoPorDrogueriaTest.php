<?php

use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Models\User;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\SinDrogueriaActual;
use Illuminate\Database\QueryException;

/*
 * Tenancy del catálogo (ADR-04): productos y categorías son de una droguería;
 * el maestro INVIMA es uno solo para todas.
 */

beforeEach(function () {
    $this->norte = Drogueria::factory()->create();
    $this->sur = Drogueria::factory()->create();
});

it('cada droguería ve solo sus productos y sus categorías', function () {
    $delNorte = Producto::factory()->deDrogueria($this->norte)->create();
    $delSur = Producto::factory()->deDrogueria($this->sur)->create();

    enDrogueria($this->norte);
    expect(Producto::pluck('id')->all())->toBe([$delNorte->id])
        ->and(Categoria::pluck('id')->all())->toBe([$delNorte->categoria_id])
        ->and(Producto::find($delSur->id))->toBeNull();

    enDrogueria($this->sur);
    expect(Producto::pluck('id')->all())->toBe([$delSur->id])
        ->and(Categoria::pluck('id')->all())->toBe([$delSur->categoria_id]);
});

it('el maestro INVIMA es el mismo para todas las droguerías y se consulta sin droguería actual', function () {
    $maestro = CatalogoMaestro::factory()->create();
    Producto::factory()->deDrogueria($this->norte)->deMaestro($maestro)->create();
    Producto::factory()->deDrogueria($this->sur)->deMaestro($maestro)->create();

    expect(CatalogoMaestro::count())->toBe(1);

    enDrogueria($this->sur);
    expect(Producto::sole()->maestro->is($maestro))->toBeTrue();
});

it('un producto y una categoría nuevos nacen en la droguería actual, sin publicar, sin destacar y sin navegar', function () {
    enDrogueria($this->sur);

    $categoria = Categoria::create(['nombre' => 'Pañales', 'slug' => 'panales'])->fresh();
    // created_by no es asignable en masa y la base lo exige (HU-04.2).
    $producto = tap(Producto::make([
        'nombre' => 'Pañales etapa 3', 'slug' => 'panales-etapa-3', 'categoria_id' => $categoria->id, 'precio' => '45900.00',
    ])->forceFill(['created_by' => User::factory()->deDrogueria($this->sur)->create()->id]))->save()->fresh();

    expect($categoria->drogueria_id)->toBe($this->sur->id)
        ->and($producto->drogueria_id)->toBe($this->sur->id)
        ->and($categoria->navegable)->toBeFalse()
        ->and($producto->publicado)->toBeFalse()
        ->and($producto->destacable)->toBeFalse();
});

it('un producto no puede quedar en una categoría de otra droguería, ni una categoría colgar de una ajena', function () {
    $ajena = Categoria::factory()->deDrogueria($this->sur)->create();
    enDrogueria($this->norte);

    // `exists:categorias,id` aceptaría ese id: no aplica el global scope. La base no.
    expect(fn () => Producto::create([
        'nombre' => 'Pañales etapa 3', 'slug' => 'panales-etapa-3', 'categoria_id' => $ajena->id, 'precio' => '45900.00',
    ]))->toThrow(QueryException::class);

    expect(fn () => Categoria::create(['nombre' => 'Etapa 3', 'slug' => 'etapa-3', 'parent_id' => $ajena->id]))
        ->toThrow(QueryException::class);

    expect(Producto::withoutGlobalScopes()->count())->toBe(0)
        ->and(Categoria::withoutGlobalScopes()->count())->toBe(1);
});

it('no se borra una categoría ni un maestro que tienen productos', function () {
    enDrogueria($this->norte);
    $producto = Producto::factory()->medicamento()->create();

    expect(fn () => $producto->categoria->delete())->toThrow(QueryException::class)
        ->and(fn () => $producto->maestro->delete())->toThrow(QueryException::class);

    expect(Producto::find($producto->id)?->categoria)->not->toBeNull();
});

it('el slug no se repite dentro de una droguería, pero sí entre droguerías; el CUM no se repite nunca', function () {
    Producto::factory()->deDrogueria($this->norte)->create(['slug' => 'panales-etapa-3']);
    Producto::factory()->deDrogueria($this->sur)->create(['slug' => 'panales-etapa-3']);
    $maestro = CatalogoMaestro::factory()->create();

    expect(fn () => Producto::factory()->deDrogueria($this->norte)->create(['slug' => 'panales-etapa-3']))
        ->toThrow(QueryException::class)
        ->and(fn () => CatalogoMaestro::factory()->create(['cum' => $maestro->cum]))
        ->toThrow(QueryException::class);
});

it('sin droguería actual no se consulta ni se crea: falla cerrado', function () {
    expect(fn () => Producto::count())->toThrow(SinDrogueriaActual::class)
        ->and(fn () => Categoria::count())->toThrow(SinDrogueriaActual::class)
        ->and(fn () => Categoria::create(['nombre' => 'Pañales', 'slug' => 'panales']))->toThrow(SinDrogueriaActual::class);

    expect(Categoria::withoutGlobalScopes()->count())->toBe(0);
});

it('un formulario no puede publicar, destacar, cambiar el maestro ni mover de droguería un producto', function () {
    enDrogueria($this->norte);
    $producto = Producto::factory()->medicamento()->create();
    $maestroOriginal = $producto->catalogo_maestro_id;
    $autor = $producto->created_by;
    $otroMaestro = CatalogoMaestro::factory()->create();

    $producto->update([
        'publicado' => true,
        'destacable' => true,
        'catalogo_maestro_id' => $otroMaestro->id,
        'drogueria_id' => $this->sur->id,
        'created_by' => $autor + 1,
        'precio' => '9900.00',
    ]);

    $guardado = Producto::withoutGlobalScopes()->find($producto->id);

    expect($guardado->precio)->toBe('9900.00')
        ->and($guardado->publicado)->toBeFalse()
        ->and($guardado->destacable)->toBeFalse()
        ->and($guardado->catalogo_maestro_id)->toBe($maestroOriginal)
        ->and($guardado->drogueria_id)->toBe($this->norte->id)
        ->and($guardado->created_by)->toBe($autor);
});

it('un formulario no puede mover de droguería una categoría', function () {
    enDrogueria($this->norte);
    $categoria = Categoria::factory()->create();

    $categoria->update(['drogueria_id' => $this->sur->id, 'nombre' => 'Bebé']);

    $guardada = Categoria::withoutGlobalScopes()->find($categoria->id);

    expect($guardada->nombre)->toBe('Bebé')
        ->and($guardada->drogueria_id)->toBe($this->norte->id);
});

it('un formulario no puede cambiar en el maestro lo que decide una regla para todas las droguerías', function () {
    $maestro = CatalogoMaestro::factory()->condicion(CondicionVenta::ControlEspecial)->refrigerado()->conPrecioMaximo('85000.00')->create();

    $maestro->update([
        'condicion_venta' => CondicionVenta::VentaLibre,
        'requiere_cadena_frio' => false,
        'precio_maximo_regulado' => '999999.00',
        'nombre_comercial' => 'NOMBRE CORREGIDO',
    ]);

    $guardado = CatalogoMaestro::find($maestro->id);

    expect($guardado->nombre_comercial)->toBe('NOMBRE CORREGIDO')
        ->and($guardado->condicion_venta)->toBe(CondicionVenta::ControlEspecial)
        ->and($guardado->requiere_cadena_frio)->toBeTrue()
        ->and($guardado->precio_maximo_regulado)->toBe('85000.00');
});
