<?php

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Contracts\ProductoCatalogo;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\SinDrogueriaActual;
use Illuminate\Support\Facades\DB;

/*
 * El contrato con el que Pedidos, Mostrador e Inventario preguntarán por un
 * producto sin importar los modelos de Catalogo. Se usa siempre por la
 * interfaz, resuelta desde el contenedor.
 */

beforeEach(function () {
    $this->drogueria = enDrogueria();
});

function consultarProducto(int $productoId): ?ProductoCatalogo
{
    return app(ConsultaCatalogo::class)->producto($productoId);
}

it('un medicamento trae su nombre, su condición de venta, su cadena de frío y su precio máximo del maestro', function () {
    $maestro = CatalogoMaestro::factory()->condicion(CondicionVenta::BajoFormula)->refrigerado()->conPrecioMaximo('85000.00')
        ->create(['nombre_comercial' => 'INSULINA GLARGINA 100 UI/ML']);
    // El nombre del producto es una etiqueta interna: la verdad es el maestro.
    $producto = Producto::factory()->deMaestro($maestro)->publicado()->create(['nombre' => 'nombre viejo', 'precio' => '79900.00']);

    expect(consultarProducto($producto->id))->toEqual(new ProductoCatalogo(
        id: $producto->id,
        nombre: 'INSULINA GLARGINA 100 UI/ML',
        esMedicamento: true,
        condicionVenta: CondicionVenta::BajoFormula,
        clasificado: true,
        requiereCadenaFrio: true,
        precio: '79900.00',
        precioMaximoRegulado: '85000.00',
        publicado: true,
    ));
});

it('un producto no farmacéutico es de venta libre, sin cadena de frío ni precio regulado', function () {
    $producto = Producto::factory()->create(['nombre' => 'Pañales etapa 3', 'precio' => '45900.00']);

    expect(consultarProducto($producto->id))->toEqual(new ProductoCatalogo(
        id: $producto->id,
        nombre: 'Pañales etapa 3',
        esMedicamento: false,
        condicionVenta: CondicionVenta::VentaLibre,
        clasificado: true,
        requiereCadenaFrio: false,
        precio: '45900.00',
        precioMaximoRegulado: null,
        publicado: false,
    ));
});

it('un medicamento que llegó del INVIMA y nadie ha clasificado se reporta sin clasificar', function () {
    $producto = Producto::factory()->deMaestro(CatalogoMaestro::factory()->porClasificar()->create())->create();

    expect(consultarProducto($producto->id)->clasificado)->toBeFalse();
});

it('el precio conserva sus dos decimales: viaja como texto, no como float', function () {
    // Como float, 1500.50 se escribiría "1500.5".
    $producto = Producto::factory()->create(['precio' => '1500.50']);

    expect(consultarProducto($producto->id)->precio)->toBe('1500.50');
});

it('no devuelve un producto de otra droguería, uno borrado ni uno que no existe', function () {
    $deOtra = Producto::factory()->deDrogueria(Drogueria::factory()->create())->create();
    $borrado = tap(Producto::factory()->create())->delete();

    expect(consultarProducto($deOtra->id))->toBeNull()
        ->and(consultarProducto($borrado->id))->toBeNull()
        ->and(consultarProducto(999_999))->toBeNull();

    // El borrado es lógico: la fila sigue ahí para la trazabilidad.
    expect(Producto::withTrashed()->find($borrado->id))->not->toBeNull();
});

it('un medicamento cuyo maestro no carga falla cerrado en vez de reportarse como venta libre', function () {
    $producto = Producto::factory()->medicamento(CondicionVenta::BajoFormula)->create();

    // Lo que hoy impide la clave foránea, simulado: si el maestro llegara a
    // tener borrado lógico o un scope de vigencia, dejaría de cargar así.
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    DB::table('catalogo_maestro')->where('id', $producto->catalogo_maestro_id)->delete();
    DB::statement('SET FOREIGN_KEY_CHECKS=1');

    expect(fn () => consultarProducto($producto->id))->toThrow(LogicException::class);
});

it('de una lista de productos dice cuáles no son medicamentos, y calla sobre los que no reconoce', function () {
    $panales = Producto::factory()->create();
    $medicamento = Producto::factory()->medicamento()->create();
    $deOtra = Producto::factory()->deDrogueria(Drogueria::factory()->create())->create();
    $borrado = tap(Producto::factory()->create())->delete();
    // No farmacéutico de la misma droguería, pero no preguntado: no debe aparecer.
    Producto::factory()->create();

    $ids = [$panales->id, $medicamento->id, $deOtra->id, $borrado->id, 999_999];

    expect(app(ConsultaCatalogo::class)->noFarmaceuticos($ids))->toBe([$panales->id])
        ->and(app(ConsultaCatalogo::class)->noFarmaceuticos([]))->toBe([]);
});

it('sin droguería actual no responde: falla cerrado', function () {
    $producto = Producto::factory()->create();
    app()->forgetScopedInstances();

    expect(fn () => consultarProducto($producto->id))->toThrow(SinDrogueriaActual::class);
});
