<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Consultas\DatosParaElMotor;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Dispensacion\MotorReglasDispensacion;
use App\Support\Auditoria\Bitacora;

/**
 * Retira de la tienda lo que ya no se puede publicar (HU-04.5, decisión del
 * propietario del 18 de noviembre de 2026: el lado seguro). Cuando cambia un
 * medicamento del maestro (el regente lo reclasifica como control especial o
 * le baja el precio máximo por debajo del precio; el INVIMA cambia sus datos
 * y vuelve a «por clasificar»), sus productos publicados se le vuelven a
 * preguntar al motor; los que ya no pasan quedan sin publicar y sin
 * destacar, con constancia en la bitácora de cada droguería. Lo que se ve en
 * el panel es lo que hay en la tienda.
 *
 * El maestro es de todas las droguerías: esto recorre los productos de todas
 * (sin el ámbito de la droguería actual) y deja cada constancia en la suya.
 * Se llama dentro de la transacción de quien cambió el maestro: si eso se
 * deshace, esto también.
 */
final class RetirarPublicacionesInvalidas
{
    public function __construct(
        private readonly MotorReglasDispensacion $motor,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * @param  list<int>  $maestroIds
     * @return int cuántos productos se retiraron
     */
    public function handle(array $maestroIds, ?int $userId, string $porQue): int
    {
        if ($maestroIds === []) {
            return 0;
        }

        $maestros = CatalogoMaestro::query()->whereKey($maestroIds)->get()->keyBy('id');
        $retirados = 0;

        $publicados = Producto::withoutGlobalScopes()
            ->whereIn('catalogo_maestro_id', $maestroIds)
            ->whereNull('deleted_at')
            ->where('publicado', true)
            ->lockForUpdate()
            ->get();

        foreach ($publicados as $producto) {
            $veredicto = $this->motor->puedePublicarse(DatosParaElMotor::de($producto, $maestros->get($producto->catalogo_maestro_id)));
            if ($veredicto->permitido) {
                continue;
            }

            $producto->forceFill(['publicado' => false, 'destacable' => false, 'version' => $producto->version + 1])->save();
            $this->bitacora->registrar('producto.retirado_de_la_tienda', $userId, 'producto', $producto->id,
                antes: ['publicado' => true, 'destacable' => (bool) $producto->getOriginal('destacable')],
                despues: ['publicado' => false, 'destacable' => false, 'regla' => $veredicto->codigoRegla, 'por_que' => $porQue],
                drogueriaId: $producto->drogueria_id,
            );
            $retirados++;
        }

        return $retirados;
    }
}
