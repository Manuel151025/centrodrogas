<?php

namespace App\Support\Trazabilidad;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * El identificador que une todo lo que causó una misma petición, job o
 * comando: logs, jobs que despacha, movimientos de inventario y auditoría
 * (regla 15 del CLAUDE.md, doc 03 §8.4).
 *
 * Vive en el Context de Laravel, y eso hace casi todo el trabajo: el Context
 * se agrega a cada línea de log como metadato y viaja dentro de cada job que
 * se despacha, que lo recupera al ejecutarse.
 *
 * Lo genera siempre el servidor. Un `X-Correlation-Id` que mande el cliente se
 * ignora: aceptarlo dejaría que alguien escriba lo que quiera en los logs y en
 * la bitácora, o que mezcle su historia con la de otra petición.
 */
final class CorrelationId
{
    public const CLAVE = 'correlation_id';

    /** Uno nuevo para la petición que empieza. */
    public static function iniciar(): string
    {
        $id = (string) Str::uuid();

        Context::add(self::CLAVE, $id);

        return $id;
    }

    /**
     * El de la petición, el job o el comando en curso. Si nada lo inició (un
     * comando de consola, un job despachado desde la consola), nace aquí y
     * queda para todo lo que siga en ese mismo contexto.
     */
    public static function actual(): string
    {
        $id = Context::get(self::CLAVE);

        return is_string($id) ? $id : self::iniciar();
    }
}
