<?php

namespace App\Support\Auditoria;

use App\Support\Tenancy\PerteneceADrogueria;
use Illuminate\Database\Eloquent\Model;

/**
 * Una fila de la bitácora `auditoria`. INMUTABLE: el modelo lo impide por
 * Eloquent y los triggers de la tabla, por cualquier otro camino.
 *
 * No se crea directamente: se escribe con Bitacora::registrar(), que revisa
 * que no entren datos que no deben quedar aquí.
 */
class RegistroAuditoria extends Model
{
    use PerteneceADrogueria;

    public const UPDATED_AT = null;

    protected $table = 'auditoria';

    protected static function booted(): void
    {
        static::updating(fn () => throw AuditoriaInmutable::alModificar());
        static::deleting(fn () => throw AuditoriaInmutable::alBorrar());
    }

    protected function casts(): array
    {
        return [
            'antes_json' => 'array',
            'despues_json' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
