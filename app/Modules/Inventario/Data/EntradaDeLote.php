<?php

namespace App\Modules\Inventario\Data;

use DateTimeImmutable;

/**
 * Lo que se verifica en la recepción técnica de un lote (Res. 1403 de 2007):
 * qué producto, de qué proveedor, qué lote, cuándo vence, cuántas unidades, a
 * qué costo, con qué factura y quién lo recibió. El "hoy" lo pone quien
 * registra la entrada.
 */
final readonly class EntradaDeLote
{
    public function __construct(
        public int $productoId,
        public int $proveedorId,
        public string $numeroLote,
        public DateTimeImmutable $fechaVencimiento,
        public int $cantidad,
        public string $costoUnitario,
        public string $numeroFactura,
        public int $recibidoPor,
        public DateTimeImmutable $hoy,
    ) {}
}
