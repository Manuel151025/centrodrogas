<?php

declare(strict_types=1);

namespace App\Modules\Shared\Enums;

/**
 * Estados del pedido (doc 03 §7).
 *
 * El enum solo nombra los estados. El grafo de transiciones vive en
 * MaquinaEstadosPedido, único autorizado a cambiar el estado de un pedido.
 */
enum EstadoPedido: string
{
    case Borrador = 'borrador';
    case PendientePago = 'pendiente_pago';
    case PendienteValidacion = 'pendiente_validacion';
    case Confirmado = 'confirmado';
    case EnAlistamiento = 'en_alistamiento';
    case Listo = 'listo';
    case EnCamino = 'en_camino';
    case Entregado = 'entregado';
    case Cancelado = 'cancelado';
    case Rechazado = 'rechazado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::PendientePago => 'Pendiente de pago',
            self::PendienteValidacion => 'Pendiente de validación',
            self::Confirmado => 'Confirmado',
            self::EnAlistamiento => 'En alistamiento',
            self::Listo => 'Listo',
            self::EnCamino => 'En camino',
            self::Entregado => 'Entregado',
            self::Cancelado => 'Cancelado',
            self::Rechazado => 'Rechazado',
        };
    }

    /** De aquí no sale: ninguna transición parte de un estado final. */
    public function esFinal(): bool
    {
        return match ($this) {
            self::Entregado, self::Cancelado, self::Rechazado => true,
            default => false,
        };
    }
}
