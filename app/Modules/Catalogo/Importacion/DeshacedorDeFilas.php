<?php

namespace App\Modules\Catalogo\Importacion;

use App\Modules\Catalogo\Actions\CambiarPrecio;
use App\Modules\Catalogo\Actions\QuitarCodigoDeBarras;
use App\Modules\Catalogo\Actions\RetirarProducto;
use App\Modules\Catalogo\Data\Gtin;
use App\Modules\Catalogo\Enums\ResultadoDeDeshacer;
use App\Modules\Catalogo\Exceptions\PrecioRechazado;
use App\Modules\Catalogo\Exceptions\RetiroRechazado;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\ImportacionFila;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Inventario\Contracts\ConsultaInventario;
use DateTimeImmutable;
use DomainException;

/**
 * Deshace lo que la importación hizo con una fila (HU-05.4, RF05-11), con
 * las mismas acciones del panel: ninguna regla se escribe dos veces, y cada
 * cambio queda en la bitácora con el `correlation_id` de la reversión.
 *
 * - **Un producto que creó o activó** se retira (RetirarProducto, HU-04.9);
 *   un medicamento que la importación reactivó vuelve a quedar retirado.
 * - **Un precio que cambió** vuelve al que tenía, con su precio tachado
 *   (CambiarPrecio).
 * - **Un código de barras que asoció** se quita (QuitarCodigoDeBarras), si
 *   sigue siendo el que asoció: apunta al mismo producto y no se volvió a
 *   asociar después.
 *
 * **Lo que cambió después de la importación no se toca.** Las acciones
 * reciben la `version` en que la importación dejó el producto
 * (`version_importada`): si alguien lo cambió, publicó o retiró después, su
 * bloqueo optimista lo rechaza. Así esa regla vive en un solo lugar, el de
 * las acciones. Tampoco se retira un producto que tuvo movimientos de
 * inventario desde la importación: lo inmutable no se borra. Una fila
 * importada antes de que existiera esta historia (sin `version_importada`)
 * no se toca.
 *
 * **Cada fila se deshace entera o nada:** primero la acción que se puede
 * rechazar (retirar, devolver el precio) y al final el código, así que un
 * rechazo llega antes de cambiar nada. Cualquier otra falla deshace la
 * transacción de la fila entera (FilaPorFila).
 */
final class DeshacedorDeFilas
{
    private const ANTES_DE_PODER_DESHACER = 'Se importó antes de que las importaciones se pudieran deshacer: no se tocó. Corríjalo desde el panel si hace falta.';

    private const CAMBIO_DESPUES = 'Alguien cambió este producto después de la importación: no se tocó.';

    public function __construct(
        private readonly RetirarProducto $retirar,
        private readonly CambiarPrecio $cambiarPrecio,
        private readonly QuitarCodigoDeBarras $quitarCodigo,
        private readonly ConsultaInventario $inventario,
    ) {}

    public function deshacer(ImportacionFila $fila, Importacion $importacion): void
    {
        $firmante = (int) $importacion->deshecha_por;

        try {
            $aviso = match (true) {
                $fila->creo_producto => $this->retirarProducto($fila, $importacion, $firmante),
                $fila->precio_antes !== null => $this->devolverPrecio($fila, $importacion, $firmante),
                default => $this->quitarCodigo($fila, $importacion, $firmante),
            };
            $this->resultado($fila, ResultadoDeDeshacer::Deshecha, $aviso);
        } catch (RetiroRechazado $rechazo) {
            $this->resultado($fila, ResultadoDeDeshacer::NoSePudo, $rechazo->conflicto ? self::CAMBIO_DESPUES : $rechazo->getMessage());
        } catch (PrecioRechazado $rechazo) {
            $this->resultado($fila, ResultadoDeDeshacer::NoSePudo, $rechazo->campo === 'version' ? self::CAMBIO_DESPUES : $rechazo->getMessage());
        } catch (DomainException $rechazo) {
            $this->resultado($fila, ResultadoDeDeshacer::NoSePudo, $rechazo->getMessage());
        }
    }

    private function retirarProducto(ImportacionFila $fila, Importacion $importacion, int $firmante): ?string
    {
        $producto = Producto::withTrashed()->find($fila->producto_id);
        if ($producto === null || $producto->trashed()) {
            return $this->quitarCodigo($fila, $importacion, $firmante) ?? 'Ya estaba retirado del catálogo.';
        }
        if ($fila->version_importada === null) {
            throw new DomainException(self::ANTES_DE_PODER_DESHACER);
        }
        $desde = DateTimeImmutable::createFromInterface($importacion->confirmado_at);
        if ($this->inventario->conMovimientosDesde([$producto->id], $desde) !== []) {
            throw new DomainException('Tuvo movimientos de inventario después de importarse: no se retira. Si no debe venderse, retírelo desde el panel cuando no le queden unidades.');
        }

        $this->retirar->handle($producto->id, $fila->version_importada, $firmante, new DateTimeImmutable('today'));

        return $this->quitarCodigo($fila, $importacion, $firmante);
    }

    private function devolverPrecio(ImportacionFila $fila, Importacion $importacion, int $firmante): ?string
    {
        if (! Producto::query()->whereKey($fila->producto_id)->exists()) {
            throw new DomainException('El producto se retiró del catálogo después de importarse: el precio no se devolvió.');
        }
        if ($fila->version_importada === null) {
            throw new DomainException(self::ANTES_DE_PODER_DESHACER);
        }

        $this->cambiarPrecio->handle(
            (int) $fila->producto_id,
            $fila->version_importada,
            (string) $fila->precio_antes,
            $fila->precio_anterior_antes === null ? null : (string) $fila->precio_anterior_antes,
            $firmante,
        );

        return $this->quitarCodigo($fila, $importacion, $firmante);
    }

    /** Quita el código que asoció la importación; un aviso si ya no es el mismo y se dejó. */
    private function quitarCodigo(ImportacionFila $fila, Importacion $importacion, int $firmante): ?string
    {
        $codigo = $fila->valores['codigo_barras'] ?? null;
        $producto = $fila->producto_id === null ? null : Producto::withTrashed()->find($fila->producto_id);
        if (! $fila->codigo_asociado || $codigo === null || $producto === null) {
            return null;
        }

        $asociado = CodigoBarras::query()->where('codigo', Gtin::desde($codigo)->canonico)->first();
        if ($asociado === null) {
            return null;
        }
        if (! $asociado->apuntaA($producto) || $asociado->created_at->gt($importacion->terminado_at)) {
            return 'El código de barras ya no era el que asoció la importación (lo cambiaron después): se dejó como está.';
        }

        $this->quitarCodigo->handle($asociado->id, $firmante);

        return null;
    }

    private function resultado(ImportacionFila $fila, ResultadoDeDeshacer $resultado, ?string $mensaje): void
    {
        $fila->forceFill(['deshecho' => $resultado, 'mensaje_deshacer' => $mensaje === null ? null : mb_substr($mensaje, 0, 255)])->save();
    }
}
