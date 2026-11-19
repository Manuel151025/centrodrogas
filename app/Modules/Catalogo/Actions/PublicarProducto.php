<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Consultas\DatosParaElMotor;
use App\Modules\Catalogo\Exceptions\PublicacionRechazada;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Dispensacion\Contracts\Vitrina;
use App\Modules\Dispensacion\MotorReglasDispensacion;
use App\Support\Auditoria\Bitacora;
use App\Support\Autorizacion\Firmante;
use Illuminate\Support\Facades\DB;

/**
 * El administrador publica o retira un producto de la tienda, y lo destaca
 * (HU-04.5, RF04-11). Lo deciden las reglas del motor, no la pantalla:
 *
 * - Publicar: `puedePublicarse` (R01 control especial, sin clasificar, R05
 *   precio por encima del máximo). Un medicamento publicado solo aparecerá
 *   cuando el cliente lo busque por su nombre (R03): eso lo aplicará la tienda
 *   preguntando al motor en cada vitrina.
 * - Destacar: `puedeExhibirseEn(Destacados)`, que niega todo medicamento
 *   (R03). Solo lo publicado se destaca. Retirar de la tienda quita el
 *   destacado.
 * - Un intento que el motor niega queda en la bitácora con la regla
 *   (criterio 1). Se escribe después de la transacción de la acción, que se
 *   deshace; si esta acción se llamara dentro de otra transacción (una
 *   publicación masiva), la constancia se iría con ella: esa tendrá que
 *   escribirla aparte.
 * - `publicado` y `destacable` son decisiones de vitrina, no el veredicto: si
 *   el regente reclasifica el medicamento después, la tienda vuelve a
 *   preguntar al motor al mostrarlo (doc 03 §6.4).
 * - Solo `productos.editar` (el administrador), con bloqueo optimista.
 */
final class PublicarProducto
{
    /** Lo que el motor niega, dicho para quien administra (los mensajes del motor son para el cliente). */
    private const PARA_EL_PANEL = [
        'R01' => 'Es de control especial: nunca se publica en la tienda en línea (Res. 1478 de 2006).',
        'SIN_CLASIFICAR' => 'Está por clasificar: el regente tiene que clasificarlo antes de publicarlo.',
        'R05' => 'Su precio supera el precio máximo regulado: corríjalo antes de publicarlo.',
    ];

    public function __construct(
        private readonly MotorReglasDispensacion $motor,
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    public function handle(int $productoId, int $versionVista, bool $publicado, bool $destacable, int $userId): Producto
    {
        $this->firmante->exigir($userId, 'Solo el administrador publica productos en la tienda.', 'productos.editar');

        // Solo lo publicado se destaca: retirarlo de la tienda le quita el destacado.
        $destacable = $destacable && $publicado;

        $negado = null;

        $producto = DB::transaction(function () use ($productoId, $versionVista, $publicado, $destacable, $userId, &$negado): ?Producto {
            // Primero el maestro y después el producto, en el mismo orden que clasificar, importar
            // y fusionar: al revés, dos operaciones cruzadas chocan en un deadlock (doc 07, #22).
            $maestroId = Producto::query()->whereKey($productoId)->value('catalogo_maestro_id');
            $maestro = $maestroId === null ? null : CatalogoMaestro::query()->lockForUpdate()->findOrFail($maestroId);
            $producto = Producto::query()->lockForUpdate()->findOrFail($productoId);
            // Si entretanto cambió de maestro (una fusión), también cambió su versión.
            if ($producto->version !== $versionVista) {
                throw PublicacionRechazada::desactualizado();
            }
            $datos = DatosParaElMotor::de($producto, $maestro);

            if ($publicado && ! ($veredicto = $this->motor->puedePublicarse($datos))->permitido) {
                $negado = PublicacionRechazada::porElMotor('publicado', (string) $veredicto->codigoRegla, self::PARA_EL_PANEL[$veredicto->codigoRegla] ?? $veredicto->mensaje);

                return null;
            }
            if ($destacable && ! ($veredicto = $this->motor->puedeExhibirseEn($datos, Vitrina::Destacados))->permitido) {
                $negado = PublicacionRechazada::porElMotor('destacable', (string) $veredicto->codigoRegla, $veredicto->codigoRegla === 'R03'
                    ? 'Un medicamento no se destaca: solo aparece cuando el cliente lo busca por su nombre.'
                    : (self::PARA_EL_PANEL[$veredicto->codigoRegla] ?? $veredicto->mensaje));

                return null;
            }

            $antes = ['publicado' => $producto->publicado, 'destacable' => $producto->destacable];
            $despues = ['publicado' => $publicado, 'destacable' => $destacable];
            if ($antes === $despues) {
                return $producto;
            }

            $producto->forceFill([...$despues, 'version' => $producto->version + 1])->save();
            $this->bitacora->registrar('producto.publicacion_cambiada', $userId, 'producto', $producto->id, antes: $antes, despues: $despues);

            return $producto->refresh();
        });

        if ($negado !== null) {
            // El intento negado queda en la bitácora (R01, criterio 1), fuera de la transacción de arriba.
            $this->bitacora->registrar('producto.publicacion_negada', $userId, 'producto', $productoId, despues: [
                'campo' => $negado->campo,
                'regla' => $negado->regla,
            ]);

            throw $negado;
        }

        return $producto;
    }
}
