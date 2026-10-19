<?php

use Illuminate\Support\Facades\DB;

/*
 * Disciplina de código, regla 16: toda clave foránea lleva `onDelete`
 * explícito. MySQL reporta NO ACTION cuando la migración no dijo nada, así
 * que la prueba recorre todas las claves del esquema y no deja pasar ninguna
 * sin decisión. Solo tiene sentido en MySQL: SQLite no expone esto igual.
 */

it('toda clave foránea del esquema dice qué pasa al borrar', function () {
    $sinDecision = collect(DB::select(
        'select table_name as tabla, constraint_name as clave from information_schema.referential_constraints
         where constraint_schema = database() and delete_rule = ?',
        ['NO ACTION'],
    ))->map(fn (object $fila): string => "{$fila->tabla}.{$fila->clave}")->all();

    expect($sinDecision)->toBe([], "Claves foráneas sin onDelete explícito:\n".implode("\n", $sinDecision));
});

it('el esquema tiene claves foráneas que revisar: la prueba anterior no pasa en vacío', function () {
    $total = DB::selectOne(
        'select count(*) as total from information_schema.referential_constraints where constraint_schema = database()',
    )->total;

    expect($total)->toBeGreaterThan(5);
});
