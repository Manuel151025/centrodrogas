<?php

namespace App\Modules\Catalogo\Contracts;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Los códigos de barras de la droguería (HU-03.4), para que Inventario y el
 * mostrador (M13) reconozcan una caja sin importar los modelos de Catalogo.
 */
interface CodigosDeBarras
{
    /** Qué producto activo de la droguería actual tiene este código. */
    public function buscar(string $leido): ResultadoDeCodigo;

    /**
     * Asocia el código al producto (si es medicamento, a su maestro), firmado
     * por quien lo asocia. Exige `inventario.registrar_entrada`.
     *
     * @throws CodigoRechazado si no es un código válido o ya es de otro producto
     * @throws AuthorizationException
     */
    public function asociar(string $leido, int $productoId, int $userId): void;
}
