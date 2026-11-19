<?php

namespace App\Modules\Catalogo\Data;

use App\Modules\Shared\Enums\CondicionVenta;

/**
 * Lo que el regente escribe para crear una referencia local del maestro
 * (HU-03.6): lo que diría el INVIMA (copiado del empaque y del registro
 * sanitario) y su clasificación, porque una local no pasa por la cola.
 */
final readonly class DatosReferenciaLocal
{
    public function __construct(
        public string $nombreComercial,
        public string $principioActivo,
        public string $concentracion,
        public string $formaFarmaceutica,
        public string $viaAdministracion,
        public string $presentacionComercial,
        public string $titular,
        public string $registroSanitario,
        public string $venceRegistro,
        public ?string $cumInvima,
        public CondicionVenta $condicion,
        public bool $requiereCadenaFrio,
        public ?string $precioMaximo,
        public ?string $motivo = null,
        /** El regente confirmó que es otra presentación de un registro que ya está en el maestro. */
        public bool $otraPresentacionDelMismoRegistro = false,
    ) {}
}
