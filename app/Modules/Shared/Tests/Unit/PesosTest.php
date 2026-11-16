<?php

use App\Modules\Shared\Valores\Pesos;

/*
 * Pesos: dinero exacto en centavos enteros, sin float (CLAUDE.md, regla 13).
 */

it('lee el texto decimal de una columna decimal(12,2) en centavos exactos', function (string $texto, int $centavos) {
    expect(Pesos::desde($texto)->centavos)->toBe($centavos);
})->with([
    'sin decimales' => ['12500', 1_250_000],
    'un decimal' => ['12500.5', 1_250_050],
    'dos decimales' => ['12500.50', 1_250_050],
    'centavos que un float no representa exacto' => ['0.10', 10],
    'el máximo de decimal(12,2)' => ['9999999999.99', 999_999_999_999],
]);

it('rechaza lo que no es un valor en pesos', function (string $texto) {
    expect(fn () => Pesos::desde($texto))->toThrow(InvalidArgumentException::class);
})->with(['-1', '1.234', '1.850,50', '12,500', '', 'abc', '1e3', '12500.', "12500\n", '12345678901']);

it('compara por centavos: un centavo de más ya supera', function () {
    expect(Pesos::desde('85000.01')->superaA(Pesos::desde('85000')))->toBeTrue()
        ->and(Pesos::desde('85000.00')->superaA(Pesos::desde('85000')))->toBeFalse()
        ->and(Pesos::desde('84999.99')->superaA(Pesos::desde('85000')))->toBeFalse();
});

it('se escribe siempre con dos decimales', function () {
    expect(Pesos::desde('12500.5')->enTexto())->toBe('12500.50')
        ->and(Pesos::desde('85000.05')->enTexto())->toBe('85000.05')
        ->and(Pesos::desde('7')->enTexto())->toBe('7.00');
});

it('para leer, como en Colombia: punto de miles, coma decimal y sin centavos si no hay', function (string $texto, string $leido) {
    expect(Pesos::desde($texto)->paraLeer())->toBe($leido);
})->with([
    'sin miles' => ['900', '$ 900'],
    'miles exactos' => ['1000', '$ 1.000'],
    'con centavos' => ['45900.50', '$ 45.900,50'],
    'un centavo' => ['45900.01', '$ 45.900,01'],
    'millones' => ['1234567.00', '$ 1.234.567'],
    'el máximo' => ['9999999999.99', '$ 9.999.999.999,99'],
    'cero' => ['0', '$ 0'],
]);
