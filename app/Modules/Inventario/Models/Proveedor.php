<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Database\Factories\ProveedorFactory;
use App\Modules\Inventario\Enums\EstadoAutorizacion;
use App\Modules\Inventario\Enums\FormatoListaProveedor;
use App\Support\Tenancy\PerteneceADrogueria;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A quién le compra la droguería (doc 03 §6.5).
 *
 * La autorización (HU-04.3a) la firma el regente con una acción, nunca un
 * formulario: `autorizado_at`, `autorizado_por`, `autorizacion_soporte`,
 * `autorizacion_vence` y `version` quedan fuera de `$fillable`.
 *
 * Qué es «autorizado en un día», en sus dos formas juntas para que cambien
 * juntas: autorizadoEn() para un proveedor cargado, scopeAutorizadosEn() para
 * preguntarle a la base. Las usa la recepción (HU-04.3).
 */
#[UseFactory(ProveedorFactory::class)]
class Proveedor extends Model
{
    use HasFactory, PerteneceADrogueria;

    protected $table = 'proveedores';

    protected $fillable = ['nombre', 'nit', 'contacto', 'telefono', 'email', 'formato_lista', 'dias_entrega', 'activo'];

    /** Sin esto, un proveedor recién creado tendría `version` nula hasta recargarlo. */
    protected $attributes = ['version' => 0];

    protected function casts(): array
    {
        return [
            'formato_lista' => FormatoListaProveedor::class,
            'dias_entrega' => 'integer',
            'activo' => 'boolean',
            'version' => 'integer',
            'autorizado_at' => 'immutable_datetime',
            'autorizacion_vence' => 'immutable_date',
        ];
    }

    /** Activo, autorizado y, si la autorización tiene fecha, vigente ese día (el último día cuenta). */
    public function autorizadoEn(DateTimeInterface $dia): bool
    {
        return $this->estadoAutorizacionEn($dia) === EstadoAutorizacion::Vigente;
    }

    /** Lo mismo, con el motivo cuando no recibe: la pantalla solo lo traduce a palabras. */
    public function estadoAutorizacionEn(DateTimeInterface $dia): EstadoAutorizacion
    {
        return match (true) {
            $this->autorizado_at === null => EstadoAutorizacion::SinAutorizar,
            ! $this->activo => EstadoAutorizacion::Inactivo,
            $this->autorizacion_vence !== null && $this->autorizacion_vence->format('Y-m-d') < $dia->format('Y-m-d') => EstadoAutorizacion::Vencida,
            default => EstadoAutorizacion::Vigente,
        };
    }

    public function scopeAutorizadosEn(Builder $consulta, DateTimeInterface $dia): void
    {
        $consulta->where('activo', true)
            ->whereNotNull('autorizado_at')
            ->where(fn (Builder $q) => $q->whereNull('autorizacion_vence')->orWhereDate('autorizacion_vence', '>=', $dia->format('Y-m-d')));
    }
}
