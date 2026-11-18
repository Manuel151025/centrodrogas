<?php

declare(strict_types=1);

namespace App\Modules\Shared\Valores;

use InvalidArgumentException;

/**
 * Una cantidad de pesos colombianos, exacta: se guarda en centavos enteros y
 * nunca pasa por float (CLAUDE.md, regla 13).
 *
 * Entra como el texto decimal que sale de una columna decimal(12,2): "12500",
 * "12500.5" o "12500.50". No admite negativos ni separadores de miles.
 */
final readonly class Pesos
{
    // `\z` y no `$`: `$` aceptaría un salto de línea final ("12500\n").
    private const FORMATO = '/^(\d{1,10})(?:\.(\d{1,2}))?\z/';

    private function __construct(public int $centavos) {}

    public static function desde(string $decimal): self
    {
        if (preg_match(self::FORMATO, $decimal, $partes) !== 1) {
            throw new InvalidArgumentException("«{$decimal}» no es un valor en pesos: se esperan dígitos y hasta dos decimales con punto.");
        }

        $fraccion = str_pad($partes[2] ?? '', 2, '0');

        return new self((int) $partes[1] * 100 + (int) $fraccion);
    }

    /** Para sumas hechas en centavos (por ejemplo, unidades × costo). */
    public static function deCentavos(int $centavos): self
    {
        if ($centavos < 0) {
            throw new InvalidArgumentException('Un valor en pesos no puede ser negativo.');
        }

        return new self($centavos);
    }

    public function superaA(self $otro): bool
    {
        return $this->centavos > $otro->centavos;
    }

    public function enTexto(): string
    {
        return intdiv($this->centavos, 100).'.'.str_pad((string) ($this->centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Como se lee un precio en Colombia: punto de miles, coma decimal y sin
     * centavos si no los hay («$ 45.900», «$ 45.900,50»). «45900.00» lo puede
     * leer un adulto mayor como cuarenta y cinco pesos.
     */
    public function paraLeer(): string
    {
        $enteros = strrev(implode('.', str_split(strrev((string) intdiv($this->centavos, 100)), 3)));
        $centavos = $this->centavos % 100;

        return '$ '.$enteros.($centavos === 0 ? '' : ','.str_pad((string) $centavos, 2, '0', STR_PAD_LEFT));
    }
}
