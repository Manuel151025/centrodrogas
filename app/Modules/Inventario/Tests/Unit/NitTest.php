<?php

use App\Modules\Inventario\Data\Nit;

/*
 * El NIT con su dígito de verificación (algoritmo de la DIAN, módulo 11).
 * Los casos reales son NIT públicos: Bancolombia y la propia DIAN.
 */

it('acepta NIT reales con su dígito, como los escribe una persona, y los guarda limpios', function (string $escrito, string $guardado) {
    expect(Nit::desde($escrito)->enTexto())->toBe($guardado);
})->with([
    'Bancolombia' => ['890903938-8', '890903938-8'],
    'la DIAN' => ['800197268-4', '800197268-4'],
    'con puntos' => ['890.903.938-8', '890903938-8'],
    'con espacios' => [' 890 903 938 - 8 ', '890903938-8'],
    'con ceros a la izquierda' => ['00890903938-8', '890903938-8'],
]);

it('rechaza el NIT sin dígito, con el dígito equivocado o que no es un número', function (string $escrito, string $mensaje) {
    expect(fn () => Nit::desde($escrito))->toThrow(InvalidArgumentException::class, $mensaje);
})->with([
    'sin dígito' => ['890903938', 'con su dígito de verificación'],
    'dígito equivocado' => ['890903938-7', 'no corresponde'],
    'con letras' => ['89090393A-8', 'con su dígito de verificación'],
    'muy corto' => ['12345-1', 'con su dígito de verificación'],
    'corto con ceros delante' => ['000012345-1', 'con su dígito de verificación'],
    'dos dígitos de verificación' => ['890903938-88', 'con su dígito de verificación'],
]);

it('cuando el resto es 0 o 1, el dígito es ese mismo resto, no 11 ni 10', function () {
    // 15 → 1×7 + 5×3 = 22, resto 0;  4 → 4×3 = 12, resto 1;  5 → 15, resto 4 → 7.
    expect(Nit::digitoDe('15'))->toBe(0)
        ->and(Nit::digitoDe('4'))->toBe(1)
        ->and(Nit::digitoDe('5'))->toBe(7);
});
