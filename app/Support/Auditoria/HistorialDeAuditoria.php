<?php

namespace App\Support\Auditoria;

use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;

/**
 * Leer la bitácora de un registro, para mostrar su historia en el panel (por
 * ejemplo, el histórico de precios de RF04-12, que ES la bitácora: HU-04.4).
 * Solo lectura; escribir sigue siendo solo por Bitacora. Quién lo hizo se
 * pregunta al proveedor de autenticación: Support no conoce el modelo de
 * Identidad.
 */
final class HistorialDeAuditoria
{
    /**
     * Lo más reciente primero.
     *
     * @param  list<string>  $acciones
     * @return list<array{cuando: DateTimeImmutable, quien: string, accion: string, antes: array<string, mixed>, despues: array<string, mixed>}>
     */
    public function de(string $modelo, int $modeloId, array $acciones, int $limite = 50): array
    {
        $registros = RegistroAuditoria::query()
            ->where('modelo', $modelo)
            // `modelo_id` es texto: comparado con un entero, MySQL no usa el índice y recorre la tabla.
            ->where('modelo_id', (string) $modeloId)
            ->whereIn('accion', $acciones)
            ->latest('id')
            ->limit($limite)
            ->get();

        $proveedor = Auth::guard('web')->getProvider();
        $nombres = [];

        return $registros->map(function (RegistroAuditoria $r) use ($proveedor, &$nombres): array {
            $id = $r->user_id;
            if ($id !== null && ! isset($nombres[$id])) {
                $usuario = $proveedor->retrieveById($id);
                $nombres[$id] = trim($usuario?->getAttribute('nombre').' '.$usuario?->getAttribute('apellidos')) ?: "Usuario #{$id}";
            }

            return [
                'cuando' => DateTimeImmutable::createFromInterface($r->created_at),
                'quien' => $id === null ? 'El sistema' : $nombres[$id],
                'accion' => $r->accion,
                'antes' => (array) $r->antes_json,
                'despues' => (array) $r->despues_json,
            ];
        })->values()->all();
    }

    /**
     * La última vez que pasó algo (por ejemplo, la última importación del
     * maestro, HU-03.5): cuándo y lo que quedó escrito después. Null si nunca.
     *
     * @return array{cuando: DateTimeImmutable, despues: array<string, mixed>}|null
     */
    public function ultima(string $accion): ?array
    {
        $registro = RegistroAuditoria::query()->where('accion', $accion)->latest('id')->first(['id', 'created_at', 'despues_json']);

        return $registro === null ? null : [
            'cuando' => DateTimeImmutable::createFromInterface($registro->created_at),
            'despues' => (array) $registro->despues_json,
        ];
    }
}
