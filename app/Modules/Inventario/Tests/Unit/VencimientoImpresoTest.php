<?php

use App\Modules\Inventario\Data\VencimientoImpreso;

/*
 * El vencimiento como viene impreso en la caja (HU-04.3, criterio 4).
 */

it('lee la fecha completa o solo mes y año; con solo mes y año, vence el último día del mes', function (string $escrito, string $fecha, bool $soloMes) {
    $leido = VencimientoImpreso::desde($escrito);

    expect($leido->fecha->format('Y-m-d'))->toBe($fecha)->and($leido->soloMes)->toBe($soloMes);
})->with([
    'día/mes/año' => ['30/06/2027', '2027-06-30', false],
    'año-mes-día' => ['2027-06-30', '2027-06-30', false],
    'mes/año' => ['06/2027', '2027-06-30', true],
    'año-mes' => ['2027-06', '2027-06-30', true],
    'febrero normal' => ['02/2027', '2027-02-28', true],
    'febrero bisiesto' => ['2/2028', '2028-02-29', true],
    'diciembre' => ['12/2027', '2027-12-31', true],
    'con espacios' => [' 1/7/2027 ', '2027-07-01', false],
]);

it('rechaza una fecha que no existe o que no se entiende, en vez de correrla a otra', function (string $escrito) {
    expect(fn () => VencimientoImpreso::desde($escrito))->toThrow(InvalidArgumentException::class);
})->with(['31/02/2027', '29/02/2027', '13/2027', '00/2027', '2027-13-01', 'junio 2027', '30-06-27', '', '06/27']);
