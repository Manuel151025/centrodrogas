<?php

namespace App\Modules\Identidad\Models;

use App\Modules\Identidad\Enums\TipoConsentimiento;
use App\Modules\Identidad\Exceptions\ConsentimientoInmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * La prueba de que un usuario autorizó algo (doc 03 §6.3, Ley 1581 de 2012).
 *
 * Lo que prueba qué aceptó quién y cuándo no cambia después de creado; lo
 * único que se escribe más tarde es la revocación. La guarda cubre el camino
 * de Eloquent: un UPDATE escrito a mano contra la tabla no pasa por aquí.
 */
class Consentimiento extends Model
{
    private const EVIDENCIA = ['user_id', 'tipo', 'version_documento', 'hash_texto', 'aceptado_at', 'ip', 'user_agent'];

    protected $table = 'consentimientos';

    protected $fillable = ['tipo', 'version_documento', 'hash_texto', 'aceptado_at', 'ip', 'user_agent'];

    protected static function booted(): void
    {
        static::updating(function (Consentimiento $consentimiento): void {
            $alterados = array_keys(array_intersect_key($consentimiento->getDirty(), array_flip(self::EVIDENCIA)));

            if ($alterados !== []) {
                throw ConsentimientoInmutable::alModificar($alterados);
            }
        });

        static::deleting(fn () => throw ConsentimientoInmutable::alBorrar());
    }

    protected function casts(): array
    {
        return [
            'tipo' => TipoConsentimiento::class,
            'aceptado_at' => 'immutable_datetime',
            'revocado_at' => 'immutable_datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
