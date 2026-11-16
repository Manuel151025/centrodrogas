<?php

namespace App\Modules\Inventario\Data;

use DateTimeImmutable;

/**
 * Una llegada de mercancía de un proveedor con su factura (HU-04.3). El «hoy»
 * lo pone quien registra: la vida útil y las vigencias se miden contra él.
 *
 * `claveIdempotencia` la genera la pantalla una vez por formulario: si la
 * misma recepción llega dos veces (una respuesta perdida y el reintento), la
 * segunda devuelve el acta de la primera en vez de duplicar el inventario.
 * `esOtraEntregaDeLaFactura` confirma que una factura que ya tiene acta llegó
 * en dos entregas.
 */
final readonly class RecepcionDeMercancia
{
    /** @param list<LineaRecibida> $lineas */
    public function __construct(
        public ?int $proveedorId,
        public string $numeroFactura,
        public array $lineas,
        public int $recibidoPor,
        public DateTimeImmutable $hoy,
        public ?string $observaciones = null,
        public ?string $claveIdempotencia = null,
        public bool $esOtraEntregaDeLaFactura = false,
    ) {}
}
