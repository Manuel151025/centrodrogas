<?php

declare(strict_types=1);

namespace App\Modules\Dispensacion\Contracts;

/**
 * La respuesta del motor (doc 03 §5): si se permite, y si no, qué regla lo
 * impide y por qué. Cruza la frontera del módulo, por eso vive en Contracts/.
 *
 * El mensaje se puede mostrar al cliente: nunca dice para qué sirve un
 * medicamento (R04) ni anuncia qué medicamentos controlados maneja la
 * droguería (R01).
 */
final readonly class Veredicto
{
    private function __construct(
        public bool $permitido,
        public ?string $codigoRegla,
        public string $mensaje,
    ) {}

    public static function permitir(): self
    {
        return new self(true, null, 'Permitido.');
    }

    public static function negar(string $codigoRegla, string $mensaje): self
    {
        return new self(false, $codigoRegla, $mensaje);
    }
}
