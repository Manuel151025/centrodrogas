<?php

namespace App\Modules\Identidad\Models;

use App\Modules\Identidad\Database\Factories\UserFactory;
use App\Modules\Identidad\Enums\PermisoBase;
use App\Modules\Identidad\Enums\TipoDocumento;
use App\Modules\Identidad\Exceptions\DocumentoIncompleto;
use App\Modules\Identidad\Exceptions\DocumentoNoAdmitidoParaTitular;
use App\Modules\Identidad\Exceptions\MayoriaDeEdadNoDeclarada;
use App\Modules\Identidad\Models\Concerns\ExigeRegistroSanitario;
use App\Modules\Identidad\Notifications\EnlaceParaCambiarClave;
use App\Modules\Identidad\Seguridad\HuellaDocumento;
use App\Support\Tenancy\AmbitoDrogueria;
use App\Support\Tenancy\Drogueria;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Clientes y personal en una sola tabla (doc 03 §6.3). Un cliente tiene
 * `drogueria_id` nulo; el personal pertenece a una droguería.
 *
 * `drogueria_id` no es asignable en masa: cambiarlo es mover a una persona de
 * droguería, y eso no puede colarse por un formulario. Tampoco
 * `mayoria_edad_declarada_at`: la pone el registro cuando la persona marca la
 * casilla, no una fecha que llegue en la petición.
 *
 * `numero_documento` se guarda cifrado (APP_KEY; APP_PREVIOUS_KEYS al rotarla)
 * y se busca por su huella (HuellaDocumento), que es única: un documento no
 * abre dos cuentas. La supresión debe vaciar los dos.
 */
#[UseFactory(UserFactory::class)]
class User extends Authenticatable
{
    use ExigeRegistroSanitario, HasFactory, Notifiable, SoftDeletes, TwoFactorAuthenticatable;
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

    /**
     * Quien puede hacer esto entra con verificación en dos pasos (ADR-13): una
     * contraseña robada no basta para cambiar precios, gestionar personal o
     * firmar una decisión sanitaria. Hoy: administrador y regente.
     */
    public const PERMISOS_QUE_EXIGEN_DOS_PASOS = [
        PermisoBase::UsuariosGestionar,
        PermisoBase::PreciosEditar,
        PermisoBase::FormulasValidar,
        PermisoBase::MaestroClasificar,
        PermisoBase::ProveedoresAutorizar,
        PermisoBase::ProveedoresGestionar,
    ];

    /** No salen al serializar: el documento (cifrado, descifrado o su huella) ni los secretos de los dos pasos. */
    protected $hidden = [
        'password', 'remember_token', 'numero_documento', 'numero_documento_hash',
        'two_factor_secret', 'two_factor_recovery_codes',
    ];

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

            if ($usuario->isDirty(['tipo_documento', 'numero_documento'])) {
                $usuario->sellarDocumento();
            }
        });

        // Un cliente se registra solo: declara su mayoría de edad. Al personal
        // lo da de alta un administrador (RF01-08).
        static::creating(function (User $usuario): void {
            if ($usuario->drogueria_id === null && $usuario->mayoria_edad_declarada_at === null) {
                throw MayoriaDeEdadNoDeclarada::alRegistrarse();
            }
        });
    }

    /**
     * Busca por documento sin descifrar nada: compara huellas. Acepta el número
     * como lo escriba la persona ("1.117.500.123").
     */
    public function scopeConDocumento(Builder $consulta, TipoDocumento $tipo, string $numero): void
    {
        $consulta->where('numero_documento_hash', app(HuellaDocumento::class)->de($tipo, $numero));
    }

    /** Guarda el número normalizado y recalcula su huella; sin número, sin huella. */
    private function sellarDocumento(): void
    {
        $numero = $this->numero_documento;

        if ($numero === null) {
            $this->numero_documento_hash = null;

            return;
        }

        $tipo = $this->tipo_documento ?? throw DocumentoIncompleto::sinTipo();

        $this->numero_documento = HuellaDocumento::normalizar($numero);
        $this->numero_documento_hash = app(HuellaDocumento::class)->de($tipo, $numero);
    }

    protected function casts(): array
    {
        return [
            'tipo_documento' => TipoDocumento::class,
            'numero_documento' => 'encrypted',
            'mayoria_edad_declarada_at' => 'immutable_datetime',
            'email_verified_at' => 'immutable_datetime',
            'telefono_verificado_at' => 'immutable_datetime',
            'ultimo_acceso_at' => 'immutable_datetime',
            'activo' => 'boolean',
            'two_factor_confirmed_at' => 'immutable_datetime',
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

    /**
     * Puede usar el panel: es personal (tiene droguería) y está activo. Lo
     * revisan el ingreso y, en cada petición, el middleware del panel: una
     * cuenta desactivada con la sesión abierta sale en la petición siguiente.
     */
    public function puedeEntrarAlPanel(): bool
    {
        return $this->drogueria_id !== null && $this->activo;
    }

    /**
     * El enlace para cambiar la contraseña solo le llega a quien puede usar el
     * panel, y sale por la cola: enviarlo dentro de la petición tardaría, y
     * tardaría solo cuando el correo existe (eso también revela quién tiene cuenta).
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        if ($this->puedeEntrarAlPanel()) {
            $this->notify(new EnlaceParaCambiarClave($token));
        }
    }

    /**
     * Debe entrar con dos pasos. Se pregunta por los permisos asignados, no por
     * el registro sanitario: un regente con el registro vencido no puede validar
     * fórmulas, pero su cuenta sigue siendo una cuenta que decide.
     */
    public function debeUsarDosPasos(): bool
    {
        $exigidos = array_map(fn (PermisoBase $permiso): string => $permiso->value, self::PERMISOS_QUE_EXIGEN_DOS_PASOS);

        return $this->getAllPermissions()->pluck('name')->intersect($exigidos)->isNotEmpty();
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
     * Tener asignado un permiso exclusivo (validar fórmulas, clasificar el
     * maestro) no basta: el registro sanitario tiene que estar vigente hoy.
     * Por aquí pasan can(), @can, el middleware de permisos de spatie y
     * hasAnyPermission().
     */
    public function hasPermissionTo($permission, $guardName = null): bool
    {
        if (! $this->tienePermisoSegunSpatie($permission, $guardName)) {
            return false;
        }

        return ! PersonalSanitario::esExclusivo($this->filterPermission($permission, $guardName)->name)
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
