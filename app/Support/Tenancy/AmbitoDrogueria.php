<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope de `drogueria_id` (ADR-04): cada consulta ve solo los datos de
 * la droguería actual.
 *
 * Con `incluyeSinDrogueria` también ve las filas con `drogueria_id` nulo. Es
 * el caso de `users`: el personal pertenece a una droguería y los clientes a
 * ninguna, así que un cliente se ve desde cualquier droguería y el personal
 * de una droguería no existe para las demás.
 */
final class AmbitoDrogueria implements Scope
{
    public function __construct(private readonly bool $incluyeSinDrogueria = false) {}

    public function apply(Builder $builder, Model $model): void
    {
        $id = app(DrogueriaActual::class)->id();
        $columna = $model->qualifyColumn('drogueria_id');

        if (! $this->incluyeSinDrogueria) {
            $builder->where($columna, $id);

            return;
        }

        $builder->where(fn (Builder $consulta) => $consulta->where($columna, $id)->orWhereNull($columna));
    }
}
