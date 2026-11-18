<?php

namespace App\Modules\Catalogo\Data;

use InvalidArgumentException;

/**
 * Un código de barras de producto (GTIN): EAN-8, UPC-A (12), EAN-13 o
 * GTIN-14, con su dígito de control (módulo 10 de GS1). Un lector que leyó
 * mal casi nunca da un dígito de control correcto: así un código errado no
 * se asocia a nada.
 *
 * Se guarda en su forma canónica de 14 cifras, con ceros a la izquierda: el
 * mismo artículo leído como UPC-A («036000291452») o como EAN-13
 * («0036000291452»), según cómo esté configurado cada lector, es un solo
 * código. Los ceros no cambian el dígito de control.
 */
final readonly class Gtin
{
    private function __construct(public string $canonico) {}

    /** @throws InvalidArgumentException con un mensaje para la persona */
    public static function desde(string $leido): self
    {
        $codigo = (string) preg_replace('/\s+/', '', $leido);

        if (preg_match('/^(\d{8}|\d{12}|\d{13}|\d{14})$/', $codigo) !== 1 || (int) $codigo === 0) {
            throw new InvalidArgumentException('Eso no es un código de barras de producto: debe tener 8, 12, 13 o 14 números.');
        }

        if (self::digitoDeControl(substr($codigo, 0, -1)) !== (int) substr($codigo, -1)) {
            throw new InvalidArgumentException('El código no se leyó bien (no cuadra su dígito de control): vuelva a pasar el lector.');
        }

        return new self(str_pad($codigo, 14, '0', STR_PAD_LEFT));
    }

    /** GS1: desde la derecha, los dígitos pesan 3, 1, 3, 1… */
    public static function digitoDeControl(string $sinControl): int
    {
        $suma = 0;
        foreach (array_reverse(str_split($sinControl)) as $posicion => $cifra) {
            $suma += (int) $cifra * ($posicion % 2 === 0 ? 3 : 1);
        }

        return (10 - $suma % 10) % 10;
    }

    /** Como viene impreso en la caja: sin los ceros de relleno, en 8, 12, 13 o 14 cifras. */
    public function paraLeer(): string
    {
        return self::legible($this->canonico);
    }

    public static function legible(string $canonico): string
    {
        $sinCeros = ltrim($canonico, '0');

        foreach ([8, 12, 13, 14] as $largo) {
            if (strlen($sinCeros) <= $largo) {
                return str_pad($sinCeros, $largo, '0', STR_PAD_LEFT);
            }
        }

        return $canonico;
    }
}
