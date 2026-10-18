<?php

namespace App\Modules\Identidad\Contracts;

use DateTimeImmutable;

/**
 * Un registro sanitario tal como lo ven los demás módulos. Va junto al
 * contrato porque Contracts/ es lo único que otro módulo puede importar.
 */
final readonly class RegistroSanitario
{
    public function __construct(
        public int $userId,
        public string $numeroRegistro,
        public string $entidadExpide,
        public DateTimeImmutable $vigenciaHasta,
    ) {}
}
