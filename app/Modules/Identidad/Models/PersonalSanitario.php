<?php

namespace App\Modules\Identidad\Models;

use App\Modules\Identidad\Database\Factories\PersonalSanitarioFactory;
use App\Modules\Identidad\Enums\PermisoBase;
use App\Modules\Identidad\Enums\TipoPersonalSanitario;
use App\Modules\Identidad\Exceptions\RegistroSanitarioRequerido;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un registro profesional del personal sanitario (doc 03 §6.3, RF01-09). */
#[UseFactory(PersonalSanitarioFactory::class)]
class PersonalSanitario extends Model
{
    use HasFactory;

    /**
     * Los permisos que exigen registro sanitario vigente, al asignarse y en
     * cada uso (RF02-04, R09): son decisiones sanitarias. Validar fórmulas,
     * clasificar el maestro (condición de venta, cadena de frío, HU-03.2) y
     * autorizar a un proveedor (HU-04.3a, Res. 1403 de 2007) y ajustar el
     * inventario de control especial (HU-04.6), dar de baja los vencidos
     * (HU-04.7) y firmar el inventario inicial (HU-05.7).
     */
    public const PERMISOS_EXCLUSIVOS = [
        PermisoBase::FormulasValidar->value,
        PermisoBase::MaestroClasificar->value,
        PermisoBase::ProveedoresAutorizar->value,
        PermisoBase::InventarioAjustarControlEspecial->value,
        PermisoBase::InventarioDarDeBaja->value,
        PermisoBase::InventarioInicial->value,
    ];

    public static function esExclusivo(string $permiso): bool
    {
        return in_array($permiso, self::PERMISOS_EXCLUSIVOS, true);
    }

    protected $table = 'personal_sanitario';

    protected $fillable = ['tipo', 'numero_registro', 'entidad_expide', 'vigencia_hasta', 'activo'];

    protected function casts(): array
    {
        return [
            'tipo' => TipoPersonalSanitario::class,
            'vigencia_hasta' => 'immutable_date',
            'activo' => 'boolean',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Los registros con los que se puede ejercer en la fecha dada: activos y
     * con `vigencia_hasta` ese día o después. El último día de vigencia todavía
     * cuenta, y el día se lee en la zona horaria de la fecha recibida.
     *
     * Es la única definición de "vigente" del módulo: la usan el permiso
     * formulas.validar y ConsultaPersonalSanitario.
     *
     * `whereDate` y no `where`: compara el día, no lo que quedó guardado.
     * Laravel guarda las fechas con hora, y SQLite, que no tiene tipo fecha,
     * compararía texto: '2026-10-20 00:00:00' > '2026-10-20' le da verdadero.
     */
    public function scopeVigentesEn(Builder $consulta, DateTimeInterface $fecha): void
    {
        $consulta->where('activo', true)->whereDate('vigencia_hasta', '>=', $fecha->format('Y-m-d'));
    }

    /**
     * RF02-04: todos los usuarios dados tienen que tener registro vigente hoy.
     *
     * @param  iterable<User>  $usuarios
     *
     * @throws RegistroSanitarioRequerido
     */
    public static function exigirVigenteA(iterable $usuarios): void
    {
        foreach ($usuarios as $usuario) {
            if (! $usuario->tieneRegistroSanitarioVigente()) {
                throw RegistroSanitarioRequerido::para($usuario);
            }
        }
    }
}
