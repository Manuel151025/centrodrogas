<?php

use App\Modules\Catalogo\Data\Gtin;

/*
 * El código de barras con su dígito de control (GS1, módulo 10). Los casos son
 * los ejemplos públicos de GS1 y de los estándares.
 */

it('acepta códigos reales de 8, 12, 13 y 14 números, y los muestra como vienen en la caja', function (string $codigo) {
    expect(Gtin::desde($codigo)->paraLeer())->toBe($codigo)
        ->and(strlen(Gtin::desde($codigo)->canonico))->toBe(14);
})->with([
    'EAN-13' => ['4006381333931'],
    'EAN-8' => ['73513537'],
    'UPC-A' => ['036000291452'],
    'GTIN-14' => ['10012345600019'],
]);

it('el mismo artículo leído como UPC-A o como EAN-13 con cero inicial es un solo código', function () {
    expect(Gtin::desde('036000291452')->canonico)->toBe('00036000291452')
        ->and(Gtin::desde('0036000291452')->canonico)->toBe('00036000291452')
        ->and(Gtin::desde('00036000291452')->canonico)->toBe('00036000291452');
});

it('quita los espacios que deja el lector', function () {
    expect(Gtin::desde(" 4006381333931\n")->paraLeer())->toBe('4006381333931');
});

it('rechaza un código mal leído (dígito de control) o que no es un código de producto', function (string $leido, string $mensaje) {
    expect(fn () => Gtin::desde($leido))->toThrow(InvalidArgumentException::class, $mensaje);
})->with([
    'dígito de control errado' => ['4006381333932', 'no se leyó bien'],
    'dos números cambiados' => ['4006381339331', 'no se leyó bien'],
    'once números' => ['40063813339', '8, 12, 13 o 14'],
    'con letras' => ['400638133393A', '8, 12, 13 o 14'],
    'vacío' => ['', '8, 12, 13 o 14'],
    'puros ceros' => ['00000000', '8, 12, 13 o 14'],
    'puros ceros, trece' => ['0000000000000', '8, 12, 13 o 14'],
]);

it('el dígito de control cuando la suma ya es múltiplo de 10 es 0, no 10', function () {
    // 0000000 suma 0 → control 0.
    expect(Gtin::digitoDeControl('0000000'))->toBe(0)
        ->and(Gtin::digitoDeControl('400638133393'))->toBe(1);
});
