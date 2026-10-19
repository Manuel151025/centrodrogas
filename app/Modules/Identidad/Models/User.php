<?php

namespace App\Modules\Identidad\Models;

use App\Modules\Identidad\Database\Factories\UserFactory;
use App\Modules\Identidad\Enums\TipoDocumento;
use App\Modules\Identidad\Exceptions\DocumentoNoAdmitidoParaTitular;
use App\Modules\Identidad\Models\Concerns\ExigeRegistroSanitario;
use App\Support\Tenancy\AmbitoDrogueria;
use App\Support\Tenancy\Drogueria;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Clientes y personal en una sola tabla (doc 03 §6.3). Un cliente tiene
 * `drogueria_id` nulo; el personal pertenece a una droguería.
 *
 * `drogueria_id` no es asignable en masa: cambiarlo es mover a una persona de
 * droguería, y eso no puede colarse por un formulario.
 */
#[UseFactory(UserFactory::class)]
class User extends Authenticatable
{
    use ExigeRegistroSanitario, HasFactory, Notifiable, SoftDeletes;
    use HasRoles {
        givePermissionTo as private otorgarPermisoSinVerificar;
        syncPermissions as private sincronizarPermisosSinVerificar;
        assignRole as private asignarRolSinVerificar;
        syncRoles as private sincronizarRolesSinVerificar;
        hasPermissionTo as private tienePermisoSegunSpatie;
    }

    /**
     * Los únicos documentos con los que se es titular de una cuenta, cliente o
     * personal: los de adulto. La tarjeta de identidad es de menores. Es la
     * única lista: el formulario de registro la reutilizará para validar.
     */
    public const DOCUMENTOS_DE_TITULAR = [
        TipoDocumento::CedulaCiudadania,
        TipoDocumento::CedulaExtranjeria,
        TipoDocumento::Pasaporte,
        TipoDocumento::PermisoProteccionTemporal,
    ];

    protected $fillable = [
        'nombre', 'apellidos', 'tipo_documento', 'numero_documento', 'email', 'telefono', 'password',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected static function booted(): void
    {
        // El personal de la droguería actual y los clientes, que no son de ninguna.
        static::addGlobalScope(new AmbitoDrogueria(incluyeSinDrogueria: true));

        // En el dominio y no solo en el formulario: cubre el registro, el alta
        // de personal (RF01-08) y cualquier otro camino de Eloquent. El
        // documento sigue siendo opcional al registrarse (RF01-01).
        static::saving(function (User $usuario): void {
            $tipo = $usuario->tipo_documento;

            if ($tipo !== null && ! in_array($tipo, self::DOCUMENTOS_DE_TITULAR, true)) {
                throw DocumentoNoAdmitidoParaTitular::para($tipo);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'tipo_documento' => TipoDocumento::class,
            'email_verified_at' => 'immutable_datetime',
            'telefono_verificado_at' => 'immutable_datetime',
            'ultimo_acceso_at' => 'immutable_datetime',
            'activo' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function drogueria(): BelongsTo
    {
        return $this->belongsTo(Drogueria::class);
    }

    public function registrosSanitarios(): HasMany
    {
        return $this->hasMany(PersonalSanitario::class);
    }

    public function direcciones(): HasMany
    {
        return $this->hasMany(Direccion::class);
    }

    public function consentimientos(): HasMany
    {
        return $this->hasMany(Consentimiento::class);
    }

    /** Tiene un registro sanitario activo que cubre la fecha dada; hoy, si no se indica. */
    public function tieneRegistroSanitarioVigente(?DateTimeInterface $fecha = null): bool
    {
        return $this->registrosSanitarios()->vigentesEn($fecha ?? now())->exists();
    }

    // --- RF02-04 al asignar --------------------------------------------------
    //
    // spatie quita lo que el usuario tenía antes de asignar lo nuevo en
    // syncPermissions() y syncRoles(); por eso se verifica en los cuatro
    // métodos, antes de que spatie escriba o borre nada.

    public function givePermissionTo(...$permissions)
    {
        $this->exigirRegistroSiRecibe(permisos: $permissions);

        return $this->otorgarPermisoSinVerificar(...$permissions);
    }

    public function syncPermissions(...$permissions)
    {
        $this->exigirRegistroSiRecibe(permisos: $permissions);

        return $this->sincronizarPermisosSinVerificar(...$permissions);
    }

    public function assignRole(...$roles)
    {
        $this->exigirRegistroSiRecibe(roles: $roles);

        return $this->asignarRolSinVerificar(...$roles);
    }

    public function syncRoles(...$roles)
    {
        $this->exigirRegistroSiRecibe(roles: $roles);

        return $this->sincronizarRolesSinVerificar(...$roles);
    }

    // --- RF02-04 en cada uso ---------------------------------------------------

    /**
     * Tener formulas.validar asignado no basta: el registro sanitario tiene
     * que estar vigente hoy. Por aquí pasan can(), @can, el middleware de
     * permisos de spatie y hasAnyPermission().
     */
    public function hasPermissionTo($permission, $guardName = null): bool
    {
        if (! $this->tienePermisoSegunSpatie($permission, $guardName)) {
            return false;
        }

        return $this->filterPermission($permission, $guardName)->name !== PersonalSanitario::PERMISO_EXCLUSIVO
            || $this->tieneRegistroSanitarioVigente();
    }

    /**
     * @param  array<int, mixed>  $permisos
     * @param  array<int, mixed>  $roles
     */
    private function exigirRegistroSiRecibe(array $permisos = [], array $roles = []): void
    {
        if ($this->incluyePermisoExclusivo($permisos) || $this->incluyeRolConPermisoExclusivo($roles)) {
            PersonalSanitario::exigirVigenteA([$this]);
        }
    }
}
