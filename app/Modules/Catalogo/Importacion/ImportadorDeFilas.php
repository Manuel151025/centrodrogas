<?php

namespace App\Modules\Catalogo\Importacion;

use App\Modules\Catalogo\Actions\ActivarProductoDesdeMaestro;
use App\Modules\Catalogo\Actions\AsociarCodigoDeBarras;
use App\Modules\Catalogo\Actions\CambiarPrecio;
use App\Modules\Catalogo\Actions\CrearProductoNoFarmaceutico;
use App\Modules\Catalogo\Contracts\CodigoRechazado;
use App\Modules\Catalogo\Data\Gtin;
use App\Modules\Catalogo\Data\NuevoProductoNoFarmaceutico;
use App\Modules\Catalogo\Enums\AccionDeFila;
use App\Modules\Catalogo\Enums\DecisionDuplicados;
use App\Modules\Catalogo\Enums\ResultadoDeFila;
use App\Modules\Catalogo\Exceptions\ActivacionRechazada;
use App\Modules\Catalogo\Exceptions\PrecioRechazado;
use App\Modules\Catalogo\Exceptions\ProductoRechazado;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\ImportacionFila;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Shared\Valores\Pesos;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Hace lo que dijo el análisis con una fila (HU-05.3), con las mismas acciones
 * del panel: ninguna regla se escribe dos veces.
 *
 * - `crear`: CrearProductoNoFarmaceutico. Si la fila se resolvió como «no es
 *   un medicamento», le pasa los parecidos como confirmados y la firma quien
 *   la resolvió: la bitácora le atribuye la confirmación a esa persona.
 * - `activar`: ActivarProductoDesdeMaestro (R05, la categoría oculta). Un
 *   medicamento retirado vuelve, como en el panel, y la fila lo dice.
 * - `actualizar`: CambiarPrecio (R05, la bitácora), si la lista decidió
 *   actualizar los precios. El precio tachado de una promoción se le pasa
 *   tal cual, y si CambiarPrecio lo rechaza (ya no es mayor que el nuevo),
 *   se cambia sin él y la fila dice que la promoción terminó.
 * - El código de barras de la fila se asocia al producto con
 *   AsociarCodigoDeBarras; si no se puede (es de otro), el producto queda y
 *   la fila dice que el código no se asoció.
 *
 * **Nada se pisa si cambió en el panel después del análisis (S3-8):** un
 * precio distinto del que vio el análisis, un producto retirado, uno igual
 * que alguien creó o activó, la `version` que cambió mientras tanto, un
 * medicamento del maestro que el regente fusionó.
 *
 * ImportarListaJob llama a cada fila en su propia transacción: lo que hace
 * una fila queda entero con su resultado, o no queda. Cada fila guarda lo
 * que necesita deshacerla (HU-05.4): si creó el producto, el precio y el
 * tachado de antes, y la `version` en que dejó el producto.
 */
final class ImportadorDeFilas
{
    public function __construct(
        private readonly CrearProductoNoFarmaceutico $crear,
        private readonly ActivarProductoDesdeMaestro $activar,
        private readonly CambiarPrecio $cambiarPrecio,
        private readonly AsociarCodigoDeBarras $asociar,
    ) {}

    public function importar(ImportacionFila $fila, Importacion $importacion): void
    {
        $firmante = (int) $importacion->confirmado_por;

        try {
            match ($fila->accion) {
                AccionDeFila::Crear => $this->crear($fila, $fila->resuelto_por ?? $firmante),
                AccionDeFila::Activar => $this->activar($fila, $firmante),
                AccionDeFila::Actualizar => DecisionDuplicados::from((string) $importacion->duplicados) === DecisionDuplicados::Ignorar
                    ? $this->resultado($fila, ResultadoDeFila::Ignorada, 'Ya existía: se dejó con su precio, como se decidió para los duplicados.')
                    : $this->actualizar($fila, $firmante),
                AccionDeFila::SinCambios => $this->sinCambios($fila, $firmante),
                AccionDeFila::Revisar => $this->resultado($fila, ResultadoDeFila::SinResolver, 'Estaba para revisar y no se resolvió: '.(string) $fila->motivo),
                AccionDeFila::Omitida => $this->resultado($fila, ResultadoDeFila::Ignorada, 'Se decidió no importarla.'),
                AccionDeFila::Error => $this->resultado($fila, ResultadoDeFila::Fallo, implode(' ', array_map(
                    fn (string $dato, string $mensaje): string => ($dato === 'fila' ? '' : CampoDeLista::from($dato)->etiqueta().': ').$mensaje,
                    array_keys($fila->errores ?? []),
                    $fila->errores ?? [],
                ))),
            };
        } catch (DomainException|AuthorizationException $rechazo) {
            $this->resultado($fila, ResultadoDeFila::Fallo, $rechazo->getMessage());
        }
    }

    private function crear(ImportacionFila $fila, int $firmante): void
    {
        $valores = $fila->valores;
        $nombre = (string) $valores['nombre'];
        $marca = $valores['marca'] ?? null;
        $presentacion = $valores['presentacion'] ?? null;

        // Alguien lo creó en el panel después del análisis: no se duplica ni se toca.
        if (Producto::query()->mismoNoFarmaceutico($nombre, $marca, $presentacion)->exists()) {
            $this->resultado($fila, ResultadoDeFila::Ignorada, 'Ya existía un producto igual (lo crearon después del análisis): no se creó otro.');

            return;
        }

        try {
            $producto = $this->crear->handle(
                new NuevoProductoNoFarmaceutico($nombre, $marca, $presentacion, $fila->categoria_id, (string) $valores['precio']),
                $firmante,
                $fila->resuelto_por !== null ? $this->confirmados($fila) : [],
            );
        } catch (ProductoRechazado $rechazo) {
            if ($rechazo->parecidos === []) {
                throw $rechazo;
            }
            // El maestro trajo un medicamento parecido después del análisis (la
            // actualización mensual): no entra como no farmacéutico (S3-1).
            $this->resultado($fila, ResultadoDeFila::Fallo, 'Se parece a medicamentos del maestro ('
                .implode(', ', array_slice(array_column($rechazo->parecidos, 'nombre'), 0, 3))
                .') y no se creó. Si no es un medicamento, créelo desde el panel de productos; si lo es, actívelo desde el maestro.');

            return;
        }

        $fila->forceFill(['producto_id' => $producto->id, 'creo_producto' => true, 'version_importada' => $producto->version])->save();
        $this->conCodigo($fila, $producto, $firmante, ResultadoDeFila::Hecho, null);
    }

    /**
     * Los CUM que la persona vio al resolver la fila, como los identifica
     * CrearProductoNoFarmaceutico: por el id de cada parecido, el `cum` del
     * maestro (en una referencia local, el suyo, no el `cum_invima` que se
     * le mostró).
     *
     * @return list<string>
     */
    private function confirmados(ImportacionFila $fila): array
    {
        $ids = array_map('intval', array_column($fila->parecidos ?? [], 'id'));

        return $ids === [] ? [] : CatalogoMaestro::query()->whereIn('id', $ids)->pluck('cum')->all();
    }

    private function activar(ImportacionFila $fila, int $firmante): void
    {
        try {
            $producto = $this->activar->handle((int) $fila->catalogo_maestro_id, (string) $fila->valores['precio'], $firmante);
        } catch (ActivacionRechazada $rechazo) {
            if ($rechazo->productoId === null) {
                throw $rechazo;
            }
            // Alguien lo activó en el panel después del análisis: no se toca.
            $this->resultado($fila, ResultadoDeFila::Ignorada, 'Ya estaba activo en la droguería (lo activaron después del análisis): no se cambió.');

            return;
        } catch (ModelNotFoundException) {
            $this->resultado($fila, ResultadoDeFila::Fallo, 'Ese medicamento cambió en el maestro después del análisis (el regente lo fusionó o lo retiró): no se activó. Actívelo desde el maestro.');

            return;
        }

        $fila->forceFill(['producto_id' => $producto->id, 'creo_producto' => true, 'version_importada' => $producto->version])->save();
        $this->conCodigo($fila, $producto, $firmante, ResultadoDeFila::Hecho,
            $producto->wasRecentlyCreated ? null : 'Estaba retirado del catálogo: se volvió a activar.');
    }

    private function actualizar(ImportacionFila $fila, int $firmante): void
    {
        $producto = Producto::query()->find($fila->producto_id);
        if ($producto === null) {
            $this->resultado($fila, ResultadoDeFila::Fallo, 'El producto se retiró del catálogo después del análisis: no se cambió.');

            return;
        }
        $nuevo = (string) $fila->valores['precio'];
        $actual = Pesos::desde((string) $producto->precio)->enTexto();
        if ($actual === $nuevo) {
            $this->conCodigo($fila, $producto, $firmante, ResultadoDeFila::Hecho, null);

            return;
        }
        if ($actual !== Pesos::desde((string) $fila->precio_actual)->enTexto()) {
            $this->resultado($fila, ResultadoDeFila::Fallo, 'El precio cambió en el panel después del análisis (ahora es '.Pesos::desde($actual)->paraLeer().'): no se pisó. Si quiere el de la lista, cámbielo en el panel.');

            return;
        }

        $aviso = null;
        $tachado = $producto->precio_anterior === null ? null : (string) $producto->precio_anterior;
        try {
            try {
                $producto = $this->cambiarPrecio->handle($producto->id, $producto->version, $nuevo, $tachado, $firmante);
            } catch (PrecioRechazado $rechazo) {
                // El tachado ya no es mayor que el nuevo: lo dice CambiarPrecio, no esta clase.
                if ($rechazo->campo !== 'precioAnterior' || $tachado === null) {
                    throw $rechazo;
                }
                $producto = $this->cambiarPrecio->handle($producto->id, $producto->version, $nuevo, null, $firmante);
                $aviso = 'Tenía un precio tachado de promoción ('.Pesos::desde($tachado)->paraLeer().') que ya no es mayor que el nuevo: se quitó la promoción.';
            }
        } catch (PrecioRechazado $rechazo) {
            if ($rechazo->campo !== 'version') {
                throw $rechazo;
            }
            $this->resultado($fila, ResultadoDeFila::Fallo, 'Alguien cambió este producto en el panel mientras se importaba la lista: no se pisó. Revise el precio en el panel.');

            return;
        }

        // Solo si el precio cambió: es lo que HU-05.4 devuelve al deshacer.
        $fila->forceFill(['precio_antes' => $actual, 'precio_anterior_antes' => $tachado, 'version_importada' => $producto->version])->save();
        $this->conCodigo($fila, $producto, $firmante, ResultadoDeFila::Hecho, $aviso);
    }

    /** El producto ya tenía ese precio; si la fila trae un código que no tiene, se le enseña. */
    private function sinCambios(ImportacionFila $fila, int $firmante): void
    {
        $producto = Producto::query()->find($fila->producto_id);
        if ($producto === null) {
            $this->resultado($fila, ResultadoDeFila::Ignorada, null);

            return;
        }
        $this->conCodigo($fila, $producto, $firmante, ResultadoDeFila::Ignorada, null);
    }

    /** Asocia el código de barras de la fila, si trae uno, y deja el resultado. */
    private function conCodigo(ImportacionFila $fila, Producto $producto, int $firmante, ResultadoDeFila $resultado, ?string $aviso): void
    {
        $codigo = $fila->valores['codigo_barras'] ?? null;
        if ($codigo !== null) {
            try {
                $asociado = $this->asociar->handle(Gtin::legible($codigo), $producto->id, $firmante);
                $fila->forceFill(['codigo_asociado' => $asociado->wasRecentlyCreated])->save();
            } catch (CodigoRechazado|AuthorizationException $rechazo) {
                // El producto ya quedó: la fila no falló, solo el código.
                $aviso = trim(($aviso ?? '').' El producto quedó, pero el código de barras no se asoció: '.$rechazo->getMessage());
            }
        }
        $this->resultado($fila, $resultado, $aviso);
    }

    private function resultado(ImportacionFila $fila, ResultadoDeFila $resultado, ?string $mensaje): void
    {
        $fila->forceFill(['resultado' => $resultado, 'mensaje' => $mensaje === null ? null : mb_substr($mensaje, 0, 255)])->save();
    }
}
