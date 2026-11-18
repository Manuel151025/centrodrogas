<?php

namespace App\Support\Auditoria;

use App\Support\Trazabilidad\CorrelationId;
use App\Support\Trazabilidad\RegistrarOrigenDeLaPeticion;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Escribe en la bitácora inmutable `auditoria` (RF02-05, HU-00). Es la única
 * puerta: una regla de arquitectura impide crear RegistroAuditoria en otro lado.
 *
 * Se llama dentro de la transacción de la acción que audita: si la acción se
 * revierte, la auditoría también, y no queda rastro de algo que no ocurrió.
 *
 * Lo que entra en `antes` y `despues` lo elige quien registra, campo por
 * campo, y solo como escalares o arreglos: nunca un objeto (un modelo, una
 * colección), que arrastraría columnas que nadie revisó. Además, como red de
 * seguridad, hay claves que no entran nunca, porque la tabla es inmutable y
 * lo que entra no se puede anonimizar después: secretos, el documento de
 * identidad y los datos de contacto de una persona. La bitácora guarda ids.
 *
 * El contenido de una fórmula médica no pasa por aquí: tendrá su propia
 * bitácora (`formula_auditoria`) y sus reglas, con el módulo Formulas (M10).
 */
final class Bitacora
{
    /** Claves que no entran, en ningún nivel del arreglo. */
    private const CLAVES_PROHIBIDAS = [
        'numero_documento', 'numero_documento_hash',
        'email', 'correo', 'telefono', 'celular', 'whatsapp', 'apellidos', 'direccion',
    ];

    /** Fragmentos que delatan un secreto en cualquier clave: `password_nuevo`, `api_token`. */
    private const FRAGMENTOS_PROHIBIDOS = ['password', 'contrasena', 'token', 'secret'];

    /**
     * @param  array<string, mixed>  $antes
     * @param  array<string, mixed>  $despues
     * @param  int|null  $drogueriaId  la droguería a la que pertenece el hecho, si no
     *                                 es la actual: algo que cambia en el maestro
     *                                 (que es de todas) y toca productos de varias
     */
    public function registrar(
        string $accion,
        ?int $userId,
        string $modelo,
        int|string $modeloId,
        array $antes = [],
        array $despues = [],
        ?int $drogueriaId = null,
    ): RegistroAuditoria {
        // Los largos son los de las columnas: un texto más largo haría fallar
        // el INSERT y, con él, la acción auditada.
        if (strlen($accion) > 60 || preg_match('/^[a-z][a-z_]*\.[a-z][a-z_]*$/', $accion) !== 1) {
            throw DatoProhibidoEnAuditoria::accion($accion);
        }

        if (strlen($modelo) > 40 || preg_match('/^[a-z][a-z_]*$/', $modelo) !== 1) {
            throw DatoProhibidoEnAuditoria::modelo($modelo);
        }

        if (mb_strlen((string) $modeloId) > 40) {
            throw DatoProhibidoEnAuditoria::modeloId((string) $modeloId);
        }

        $registro = new RegistroAuditoria;
        $registro->forceFill([
            ...($drogueriaId === null ? [] : ['drogueria_id' => $drogueriaId]),
            'user_id' => $userId,
            'accion' => $accion,
            'modelo' => $modelo,
            'modelo_id' => (string) $modeloId,
            'antes_json' => $antes === [] ? null : $this->normalizar($antes),
            'despues_json' => $despues === [] ? null : $this->normalizar($despues),
            'ip' => Context::getHidden(RegistrarOrigenDeLaPeticion::IP),
            'user_agent' => Context::getHidden(RegistrarOrigenDeLaPeticion::NAVEGADOR),
            'correlation_id' => CorrelationId::actual(),
        ])->save();

        return $registro;
    }

    /**
     * Revisa las claves y deja los valores en algo que JSON guarda sin
     * sorpresas: un enum como su valor, una fecha como ISO 8601. Cualquier
     * otro objeto se rechaza.
     *
     * @param  array<mixed>  $datos
     * @return array<mixed>
     */
    private function normalizar(array $datos): array
    {
        $limpios = [];

        foreach ($datos as $clave => $valor) {
            $nombre = mb_strtolower((string) $clave);

            if (in_array($nombre, self::CLAVES_PROHIBIDAS, true) || Str::contains($nombre, self::FRAGMENTOS_PROHIBIDOS)) {
                throw DatoProhibidoEnAuditoria::clave((string) $clave);
            }

            $limpios[$clave] = match (true) {
                is_array($valor) => $this->normalizar($valor),
                $valor instanceof BackedEnum => $valor->value,
                $valor instanceof DateTimeInterface => $valor->format(DateTimeInterface::ATOM),
                is_object($valor) => throw DatoProhibidoEnAuditoria::objeto((string) $clave, $valor),
                default => $valor,
            };
        }

        return $limpios;
    }
}
