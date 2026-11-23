<?php

namespace App\Modules\Inventario\Data;

use App\Modules\Shared\Enums\TipoMovimiento;
use DateTimeImmutable;

/**
 * Un lote que entra al inventario (ADR-15, ADR-16): qué producto, qué lote,
 * cuándo vence, cuántas unidades, a qué costo, con qué documento y quién.
 *
 * - Por compra (`entrada_compra`, la recepción técnica): de un proveedor, con
 *   su factura (`documento`) y su costo.
 * - Por inventario inicial (`inventario_inicial`, HU-05.7): sin proveedor; el
 *   documento es el acta, y el costo puede no saberse.
 *
 * El "hoy" lo pone quien registra la entrada.
 */
final readonly class EntradaDeLote
{
    public function __construct(
        public int $productoId,
        public ?int $proveedorId,
        public string $numeroLote,
        public DateTimeImmutable $fechaVencimiento,
        public int $cantidad,
        public ?string $costoUnitario,
        public string $documento,
        public int $recibidoPor,
        public DateTimeImmutable $hoy,
        public TipoMovimiento $tipo = TipoMovimiento::EntradaCompra,
    ) {}
}
