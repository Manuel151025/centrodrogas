<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Database\Factories\LoteFactory;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Enums\OrigenLote;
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
            'origen' => OrigenLote::class,
            'version' => 'integer',
            'estado' => EstadoLote::class,
            'bloqueado_at' => 'immutable_datetime',
        ];
    }

    /**
     * Disponible y con unidades. No basta para vender: falta la fecha, que
     * depende del producto. "Vendible" lo define Consultas\LotesVendibles.
     */
    public function scopeConUnidadesDisponibles(Builder $consulta): void
    {
        $consulta->where('estado', EstadoLote::Disponible)->where('cantidad_actual', '>', 0);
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
