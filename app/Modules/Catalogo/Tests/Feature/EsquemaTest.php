<?php

use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Shared\Enums\CondicionVenta;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Los nombres de tabla y columna son los del doc 03 §6.4, exactamente; el
 * stock de `productos` pasa a Inventario (ADR-11, propuesta). La lista está
 * copiada del documento: si cambia el esquema, esta prueba falla, y si cambia
 * el documento, hay que cambiarla a mano junto con él.
 */

it('crea la tabla con las columnas exactas del doc 03 §6.4', function (string $tabla, array $columnas) {
    expect(Schema::getColumnListing($tabla))->toEqualCanonicalizing($columnas);
})->with([
    'catalogo_maestro' => ['catalogo_maestro', [
        'id', 'cum', 'origen', 'drogueria_id', 'cum_invima', 'registro_sanitario', 'expediente_invima', 'nombre_comercial', 'principio_activo',
        'concentracion', 'forma_farmaceutica', 'via_administracion',
        'presentacion_comercial', 'laboratorio', 'titular_registro', 'condicion_venta', 'codigo_atc',
        'requiere_cadena_frio', 'precio_maximo_regulado', 'estado_registro', 'vence_registro',
        'estado_cum', 'ausente_desde', 'clasificado_at', 'clasificado_por', 'creado_por', 'fusion_propuesta_con', 'fusionada_con', 'version',
        'created_at', 'updated_at',
    ]],
    'categorias' => ['categorias', [
        'id', 'drogueria_id', 'nombre', 'slug', 'parent_id', 'orden', 'icono', 'navegable', 'activa',
        'created_at', 'updated_at',
    ]],
    'productos' => ['productos', [
        'id', 'drogueria_id', 'catalogo_maestro_id', 'nombre', 'slug', 'slug_vigente', 'categoria_id', 'marca', 'presentacion',
        'precio', 'precio_anterior', 'imagen_principal', 'publicado', 'permite_domicilio', 'destacable',
        'created_by', 'version', 'created_at', 'updated_at', 'deleted_at',
    ]],
]);

it('el dinero se guarda como decimal(12,2), nunca como float', function (string $tabla, string $columna) {
    $tipo = DB::selectOne(
        'select column_type as tipo from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?',
        [$tabla, $columna],
    )->tipo;

    expect($tipo)->toBe('decimal(12,2)');
})->with([
    ['catalogo_maestro', 'precio_maximo_regulado'],
    ['productos', 'precio'],
    ['productos', 'precio_anterior'],
]);

/** Una fila del maestro escrita a mano, sin pasar por el modelo, menos las columnas dadas. */
function filaDeMaestroSin(string ...$columnas): array
{
    $fila = CatalogoMaestro::factory()->make()->getAttributes();
    $fila['condicion_venta'] = CondicionVenta::BajoFormula->value;

    return array_diff_key($fila, array_flip($columnas));
}

it('el maestro no acepta un medicamento sin decir si requiere cadena de frío ni su condición de venta', function (string $columna) {
    expect(fn () => DB::table('catalogo_maestro')->insert(filaDeMaestroSin($columna)))
        ->toThrow(QueryException::class);
})->with(['requiere_cadena_frio', 'condicion_venta']);

it('el maestro sí acepta la fila completa: la prueba anterior falla por la columna que falta', function () {
    DB::table('catalogo_maestro')->insert(filaDeMaestroSin());

    expect(DB::table('catalogo_maestro')->count())->toBe(1);
});
