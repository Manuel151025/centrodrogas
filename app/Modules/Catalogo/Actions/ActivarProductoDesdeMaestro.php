<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Data\PrecioEscrito;
use App\Modules\Catalogo\Exceptions\ActivacionRechazada;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Dispensacion\Contracts\DatosProducto;
use App\Modules\Dispensacion\MotorReglasDispensacion;
use App\Modules\Shared\Valores\Pesos;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * El administrador activa un medicamento del maestro para venderlo en su
 * droguería escribiendo solo el precio (HU-04.1, RF04-01).
 *
 * - Solo el administrador (productos.crear y precios.editar; decisión del
 *   propietario). La acción lo exige a quien firma, no solo la pantalla.
 * - R05 lo decide el motor, con el maestro bloqueado: si el regente baja el
 *   máximo en ese instante, una de las dos espera a la otra.
 * - El texto del medicamento es el del maestro, la única fuente (R04): el
 *   producto guarda el nombre solo como etiqueta interna, y ni marca ni
 *   presentación propias. ConsultaCatalogo y la ficha leen el maestro.
 * - Va a la categoría «Medicamentos», oculta, que el sistema crea la primera
 *   vez (decisión del propietario): agrupar medicamentos por para qué sirven
 *   sería información de indicación.
 * - Lo que está por clasificar se puede activar y recibir; no se publica ni se
 *   vende hasta que el regente lo clasifique: eso lo niega el motor.
 * - Una sola vez por droguería (lo garantiza la base). Si estaba borrado, se
 *   restaura como uno nuevo: sin publicar, sin destacar y sin precio anterior
 *   (lo que tenía era de otro momento; publicarlo es HU-04.5).
 * - Se bloquea la fila del maestro, no la del producto: un SELECT … FOR
 *   UPDATE sobre un producto que todavía no existe toma un bloqueo de hueco, y
 *   dos activaciones a la vez (también de medicamentos distintos) se cruzaban
 *   en un deadlock (verificado en MySQL 8.4).
 */
final class ActivarProductoDesdeMaestro
{
    public const SLUG_CATEGORIA = 'medicamentos';

    private const INTENTOS_ANTE_DEADLOCK = 3;

    public function __construct(
        private readonly MotorReglasDispensacion $motor,
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(int $maestroId, string $precio, int $userId): Producto
    {
        $this->firmante->exigir($userId, 'Solo el administrador activa medicamentos y les pone precio.', 'productos.crear', 'precios.editar');

        try {
            $precio = PrecioEscrito::aTexto($precio) ?? throw new InvalidArgumentException;
        } catch (InvalidArgumentException) {
            throw ActivacionRechazada::precioInvalido();
        }

        // En su propia transacción, antes: si dos activan por primera vez a la
        // vez, la segunda ve la categoría que creó la primera.
        $categoria = $this->categoriaMedicamentos();

        try {
            return DB::transaction(fn (): Producto => $this->activar($maestroId, $precio, $categoria, $userId), self::INTENTOS_ANTE_DEADLOCK);
        } catch (UniqueConstraintViolationException $error) {
            if (! str_contains($error->getMessage(), 'productos_un_maestro_por_drogueria')) {
                throw $error;
            }

            throw ActivacionRechazada::yaActivo((int) Producto::query()->where('catalogo_maestro_id', $maestroId)->value('id'));
        }
    }

    private function activar(int $maestroId, string $precio, Categoria $categoria, int $userId): Producto
    {
        $maestro = CatalogoMaestro::query()->lockForUpdate()->findOrFail($maestroId);
        // Una referencia local que el INVIMA ya trae se fusiona primero (HU-03.6): si no, quedarían dos productos.
        if ($maestro->esLocal() && $maestro->fusion_propuesta_con !== null) {
            throw ActivacionRechazada::localPorFusionar();
        }
        $this->exigirPrecioPermitido($maestro, $precio);

        $existente = Producto::withTrashed()->where('catalogo_maestro_id', $maestro->id)->first();

        if ($existente !== null && ! $existente->trashed()) {
            throw ActivacionRechazada::yaActivo($existente->id);
        }

        $producto = $existente ?? new Producto;
        $restaurado = $existente !== null;

        $producto->forceFill([
            'catalogo_maestro_id' => $maestro->id,
            'nombre' => Str::limit($maestro->nombre_comercial, 255, ''),
            'slug' => Str::slug(Str::limit($maestro->nombre_comercial, 150, '')).'-'.$maestro->cum,
            'categoria_id' => $categoria->id,
            'marca' => null,
            'presentacion' => null,
            'precio' => $precio,
            'precio_anterior' => null,
            'publicado' => false,
            'destacable' => false,
            'permite_domicilio' => true,
            'created_by' => $restaurado ? $producto->created_by : $userId,
            'deleted_at' => null,
            // Restaurarlo cambia su precio: una ficha abierta antes no lo pisa (regla 9).
            'version' => $restaurado ? $producto->version + 1 : 0,
        ])->save();

        $this->bitacora->registrar($restaurado ? 'producto.reactivado' : 'producto.activado', $userId, 'producto', $producto->id, despues: [
            'catalogo_maestro_id' => $maestro->id,
            'precio' => $precio,
        ]);

        return $producto->refresh();
    }

    /** R05, preguntado al motor: la regla vive allí y solo allí. */
    private function exigirPrecioPermitido(CatalogoMaestro $maestro, string $precio): void
    {
        $maximo = $maestro->precio_maximo_regulado;

        $veredicto = $this->motor->precioPermitido(new DatosProducto(
            productoId: 0,
            esMedicamento: true,
            condicionVenta: $maestro->condicion_venta,
            clasificado: ! $maestro->porClasificar(),
            precio: Pesos::desde($precio),
            precioMaximoRegulado: $maximo === null ? null : Pesos::desde((string) $maximo),
        ));

        if (! $veredicto->permitido) {
            throw ActivacionRechazada::superaElMaximo(Pesos::desde($precio)->paraLeer(), Pesos::desde((string) $maximo)->paraLeer());
        }
    }

    /** La categoría oculta de los medicamentos de esta droguería; se crea la primera vez. */
    private function categoriaMedicamentos(): Categoria
    {
        try {
            return Categoria::query()->firstOrCreate(
                ['slug' => self::SLUG_CATEGORIA],
                ['nombre' => 'Medicamentos', 'navegable' => false, 'activa' => true, 'orden' => 0],
            );
        } catch (UniqueConstraintViolationException) {
            return Categoria::query()->where('slug', self::SLUG_CATEGORIA)->firstOrFail();
        }
    }
}
