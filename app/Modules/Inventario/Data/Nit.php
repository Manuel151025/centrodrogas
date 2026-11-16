<?php

namespace App\Modules\Inventario\Data;

use InvalidArgumentException;

/**
 * El NIT de un proveedor, con su dígito de verificación (algoritmo de la DIAN,
 * módulo 11). Se acepta como lo escribe una persona («890.903.938-8»,
 * «890903938 - 8») y se guarda sin puntos ni espacios: «890903938-8».
 *
 * El dígito es obligatorio: sin él no se puede saber si el número está bien
 * copiado, y un NIT mal copiado sería otro proveedor.
 */
final readonly class Nit
{
    /** Pesos de la DIAN, del dígito de la derecha hacia la izquierda. */
    private const PESOS = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];

    private function __construct(public string $numero, public int $digito) {}

    /** @throws InvalidArgumentException con un mensaje para la persona */
    public static function desde(string $escrito): self
    {
        $limpio = (string) preg_replace('/[\s.]+/', '', $escrito);

        // Los ceros a la izquierda no cambian el dígito (pesan cero): sin
        // quitarlos, «0890903938-8» sería otro NIT para el UNIQUE de la base.
        if (preg_match('/^0*([1-9]\d{5,14})-(\d)$/', $limpio, $partes) !== 1) {
            throw new InvalidArgumentException('Escribe el NIT con su dígito de verificación, por ejemplo 890903938-8.');
        }

        if (self::digitoDe($partes[1]) !== (int) $partes[2]) {
            throw new InvalidArgumentException('El dígito de verificación no corresponde a ese NIT: revisa que esté bien copiado.');
        }

        return new self($partes[1], (int) $partes[2]);
    }

    public static function digitoDe(string $numero): int
    {
        $suma = 0;
        foreach (array_reverse(str_split($numero)) as $posicion => $cifra) {
            $suma += (int) $cifra * self::PESOS[$posicion];
        }
        $resto = $suma % 11;

        return $resto < 2 ? $resto : 11 - $resto;
    }

    public function enTexto(): string
    {
        return "{$this->numero}-{$this->digito}";
    }
}
