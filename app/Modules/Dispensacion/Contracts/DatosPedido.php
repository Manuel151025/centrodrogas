<?php

declare(strict_types=1);

namespace App\Modules\Dispensacion\Contracts;

/** Un pedido web por confirmar: sus líneas y las fórmulas que lo acompañan. */
final readonly class DatosPedido
{
    /**
     * @param  list<DatosLineaPedido>  $lineas
     * @param  list<DatosFormula>  $formulas
     */
    public function __construct(
        public array $lineas,
        public array $formulas = [],
    ) {}
}
