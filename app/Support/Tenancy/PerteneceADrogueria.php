<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Model;

/**
 * Una tabla de negocio con `drogueria_id` obligatorio (ADR-04): cada
 * consulta ve solo la droguería actual, y cada fila nueva nace en ella.
 *
 * Las dos cosas fallan cerrado: sin droguería actual no se consulta ni se
 * crea nada. Una fila con `drogueria_id` puesto a mano conserva el suyo; el
 * campo no es asignable en masa, así que ningún formulario lo trae.
 *
 * `users` no lo usa: allí `drogueria_id` es nulo para los clientes.
 */
trait PerteneceADrogueria
{
    public static function bootPerteneceADrogueria(): void
    {
        static::addGlobalScope(new AmbitoDrogueria);

        static::creating(function (Model $modelo): void {
            $modelo->drogueria_id ??= app(DrogueriaActual::class)->id();
        });
    }
}
