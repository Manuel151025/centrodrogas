<?php

namespace App\Modules\Catalogo\Models;

use App\Modules\Catalogo\Consultas\IndiceDePalabras;
use App\Modules\Catalogo\Database\Factories\CatalogoMaestroFactory;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Tenancy\DrogueriaActual;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una presentación de un medicamento según el INVIMA (doc 03 §6.4, RF03-01).
 *
 * Lo del INVIMA es compartido por todas las droguerías. Sus datos los dicta
 * el registro sanitario, no la droguería: actualizar el maestro nunca toca
 * precios ni stock (RF03-06).
 *
 * Las referencias locales (HU-03.6, `origen = local`) son de una droguería:
 * las crea su regente para un medicamento que todavía no está en el listado.
 * El global scope `visibles` deja ver lo del INVIMA y las locales de la
 * droguería actual que no se hayan fusionado; sin droguería actual, solo lo
 * del INVIMA. Quien necesite otra cosa (la importación, la lista de locales)
 * lo pide explícitamente.
 *
 * Fuera de `$fillable` queda lo que decide una regla para todas las
 * droguerías a la vez: `condicion_venta` (R01–R03), `requiere_cadena_frio`
 * (R10), `precio_maximo_regulado` (R05) y quién y cuándo los clasificó. La
 * fuente pública no los trae: la importación deja lo nuevo *por clasificar*
 * (bajo fórmula y con cadena de frío, y la base no admite otra cosa) y los
 * decide el regente (HU-03.2).
 */
#[UseFactory(CatalogoMaestroFactory::class)]
class CatalogoMaestro extends Model
{
    use HasFactory;

    protected $table = 'catalogo_maestro';

    /**
     * El grupo terapéutico dice para qué sirve el medicamento: es interno y no
     * sale en ninguna serialización (R04, HU-03.1 criterio 7).
     */
    protected $hidden = ['codigo_atc'];

    /** El valor por defecto de la columna, también en un modelo recién creado (bloqueo optimista). */
    protected $attributes = ['version' => 0];

    protected $fillable = [
        'cum', 'registro_sanitario', 'expediente_invima', 'nombre_comercial', 'principio_activo',
        'concentracion', 'forma_farmaceutica', 'via_administracion',
        'presentacion_comercial', 'laboratorio', 'titular_registro', 'codigo_atc',
        'estado_registro', 'vence_registro', 'estado_cum',
    ];

    /**
     * El índice de palabras del buscador sigue al texto (HU-03.3). La
     * importación del INVIMA escribe sin eventos y lo reconstruye ella misma.
     */
    public const ORIGEN_INVIMA = 'invima';

    public const ORIGEN_LOCAL = 'local';

    protected static function booted(): void
    {
        static::addGlobalScope('visibles', function (Builder $consulta): void {
            $drogueria = app(DrogueriaActual::class)->idSiHay();
            $consulta->whereNull('catalogo_maestro.fusionada_con')
                ->where(fn (Builder $de) => $de->whereNull('catalogo_maestro.drogueria_id')
                    ->when($drogueria !== null, fn (Builder $o) => $o->orWhere('catalogo_maestro.drogueria_id', $drogueria)));
        });

        static::saved(function (CatalogoMaestro $maestro): void {
            if ($maestro->wasRecentlyCreated || $maestro->wasChanged(IndiceDePalabras::CAMPOS)) {
                app(IndiceDePalabras::class)->reconstruir([$maestro->id]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'condicion_venta' => CondicionVenta::class,
            'requiere_cadena_frio' => 'boolean',
            'precio_maximo_regulado' => 'decimal:2',
            'vence_registro' => 'immutable_date',
            'ausente_desde' => 'immutable_date',
            'drogueria_id' => 'integer',
            'creado_por' => 'integer',
            'fusion_propuesta_con' => 'integer',
            'fusionada_con' => 'integer',
            'clasificado_at' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }

    public function esLocal(): bool
    {
        return $this->origen === self::ORIGEN_LOCAL;
    }

    public function porClasificar(): bool
    {
        return $this->clasificado_at === null;
    }

    /**
     * Una referencia local que el INVIMA ya trae (HU-03.6): el regente tiene
     * que fusionarla antes de activarla, o quedarían dos productos del mismo
     * medicamento. Lo usan la activación y la importación (HU-05.2).
     */
    public function pendienteDeFusion(): bool
    {
        return $this->esLocal() && $this->fusion_propuesta_con !== null;
    }

    /**
     * El registro INVIMA está vigente ese día: el INVIMA lo da por «Vigente» y
     * su fecha de vencimiento, si la trae, no ha pasado (el último día cuenta).
     * Para recibir mercancía (HU-04.3, decisión del propietario). Qué estados
     * permiten VENDER sigue pendiente de la asesoría legal (doc 03 §6.4 #5).
     *
     * Lo que dejó de figurar en el listado de vigentes (también un CUM que el
     * INVIMA inactivó) no está vigente aunque su última fila dijera «Vigente»
     * (HU-03.5). El estado se compara sin importar mayúsculas: si el INVIMA
     * escribe «VIGENTE», no todo el maestro deja de estar vigente.
     */
    public function registroVigenteEn(DateTimeInterface $dia): bool
    {
        return $this->ausente_desde === null
            && mb_strtolower(trim((string) $this->estado_registro)) === 'vigente'
            && ($this->vence_registro === null || $this->vence_registro->format('Y-m-d') >= $dia->format('Y-m-d'));
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }
}
