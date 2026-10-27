<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Database\Factories\LoteFactory;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Support\Tenancy\PerteneceADrogueria;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una entrada de un lote de un producto (doc 03 §6.5, ADR-12).
 *
 * Nada es asignable en masa: la cantidad, el estado y el bloqueo solo cambian
 * por una acción del módulo, y cada cambio de cantidad deja su movimiento.
 */
#[UseFactory(LoteFactory::class)]
class Lote extends Model
{
    use HasFactory, PerteneceADrogueria;

    protected $table = 'lotes';

    protected function casts(): array
    {
        return [
            'fecha_vencimiento' => 'immutable_date',
            'fecha_ingreso' => 'immutable_date',
            'cantidad_inicial' => 'integer',
            'cantidad_actual' => 'integer',
            'costo_unitario' => 'decimal:2',
            'version' => 'integer',
            'estado' => EstadoLote::class,
            'bloqueado_at' => 'immutable_datetime',
        ];
    }

    /**
     * Lo único que se puede vender (R12): disponible, con unidades y con fecha
     * de vencimiento DESPUÉS del día dado. El día del vencimiento ya no se
     * vende, y un lote cuya fecha pasó no se vende aunque nadie haya cambiado
     * su estado a `vencido`.
     *
     * `fecha_vencimiento` es una columna DATE, así que basta comparar el día
     * con `where` (y el índice se usa); `whereDate` envolvería la columna en
     * date(). El "hoy" se lee en la zona horaria de la aplicación, venga en la
     * que venga el objeto.
     */
    public function scopeVendiblesEn(Builder $consulta, DateTimeInterface $hoy): void
    {
        $consulta->where('estado', EstadoLote::Disponible)
            ->where('cantidad_actual', '>', 0)
            ->where('fecha_vencimiento', '>', self::dia($hoy));
    }

    /** El día de una fecha en la zona horaria de la aplicación (America/Bogota). */
    public static function dia(DateTimeInterface $fecha): string
    {
        return DateTimeImmutable::createFromInterface($fecha)
            ->setTimezone(new DateTimeZone(date_default_timezone_get()))
            ->format('Y-m-d');
    }

    /** FEFO: primero el que vence primero; entre iguales, el que entró primero. */
    public function scopeEnOrdenFefo(Builder $consulta): void
    {
        $consulta->orderBy('fecha_vencimiento')->orderBy('id');
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class);
    }
}
