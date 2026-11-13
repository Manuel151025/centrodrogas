<?php

use App\Modules\Dispensacion\Contracts\DatosFormula;
use App\Modules\Dispensacion\Contracts\DatosLineaPedido;
use App\Modules\Dispensacion\Contracts\DatosPedido;
use App\Modules\Dispensacion\Contracts\DatosProducto;
use App\Modules\Dispensacion\Contracts\Veredicto;
use App\Modules\Dispensacion\Contracts\Vitrina;
use App\Modules\Dispensacion\MotorReglasDispensacion;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Modules\Shared\Enums\EstadoFormula;
use App\Modules\Shared\Valores\Pesos;

/*
 * Las reglas R01–R06 del motor (doc 03 §5), con la vigencia de R08. Cada
 * regla con su caso que permite y su caso que niega, sin base de datos ni
 * Laravel: el motor es puro.
 */

const AHORA_DEL_MOTOR = '2026-10-27 10:00';

function datosDelProducto(CondicionVenta $condicion = CondicionVenta::VentaLibre, bool $esMedicamento = true, string $precio = '10000.00', ?string $maximo = null, int $id = 1, bool $clasificado = true): DatosProducto
{
    return new DatosProducto($id, $esMedicamento, $condicion, $clasificado, Pesos::desde($precio), $maximo === null ? null : Pesos::desde($maximo));
}

function datosNoFarmaceutico(int $id = 2): DatosProducto
{
    return datosDelProducto(CondicionVenta::VentaLibre, esMedicamento: false, id: $id);
}

/** @param  list<int>  $productos */
function formulaValidada(array $productos, string $vence = '2026-12-31'): DatosFormula
{
    return new DatosFormula(EstadoFormula::Validada, $productos, new DateTimeImmutable($vence));
}

function motorDeReglas(): MotorReglasDispensacion
{
    return new MotorReglasDispensacion;
}

function confirmar(DatosPedido $pedido): Veredicto
{
    return motorDeReglas()->puedeConfirmarsePedido($pedido, new DateTimeImmutable(AHORA_DEL_MOTOR));
}

expect()->extend('toPermitir', fn () => $this->toBeInstanceOf(Veredicto::class)->permitido->toBeTrue());
expect()->extend('toNegarPor', function (string $regla) {
    $this->toBeInstanceOf(Veredicto::class);
    expect($this->value->permitido)->toBeFalse()->and($this->value->codigoRegla)->toBe($regla);

    return $this;
});

// --- Datos de entrada -------------------------------------------------------

it('no acepta un producto que no es medicamento pero dice requerir fórmula o ser de control especial', function (CondicionVenta $condicion) {
    expect(fn () => datosDelProducto($condicion, esMedicamento: false))->toThrow(InvalidArgumentException::class);
})->with([CondicionVenta::BajoFormula, CondicionVenta::ControlEspecial]);

it('no acepta un producto que no es medicamento pero dice estar sin clasificar', function () {
    expect(fn () => datosDelProducto(CondicionVenta::VentaLibre, esMedicamento: false, clasificado: false))->toThrow(InvalidArgumentException::class);
});

// --- Sin clasificar ---------------------------------------------------------

describe('un medicamento que el regente no ha clasificado no se vende ni se publica por la web', function () {
    it('niega publicar, exhibir en cualquier vitrina, agregar al carrito, confirmar y mostrar ficha', function () {
        $sinClasificar = datosDelProducto(CondicionVenta::BajoFormula, clasificado: false);

        expect(motorDeReglas()->puedePublicarse($sinClasificar))->toNegarPor('SIN_CLASIFICAR')
            ->and(motorDeReglas()->puedeAgregarseAlCarrito($sinClasificar, 1, 50))->toNegarPor('SIN_CLASIFICAR')
            ->and(confirmar(new DatosPedido([new DatosLineaPedido($sinClasificar, 1, 50)], [formulaValidada([$sinClasificar->productoId])])))->toNegarPor('SIN_CLASIFICAR')
            ->and(motorDeReglas()->camposPublicosPermitidos($sinClasificar))->toBe([]);

        foreach (Vitrina::cases() as $vitrina) {
            expect(motorDeReglas()->puedeExhibirseEn($sinClasificar, $vitrina))->toNegarPor('SIN_CLASIFICAR');
        }
    });

    it('el mismo medicamento, ya clasificado, sí se publica y se vende con su fórmula', function () {
        $clasificado = datosDelProducto(CondicionVenta::BajoFormula);

        expect(motorDeReglas()->puedePublicarse($clasificado))->toPermitir()
            ->and(confirmar(new DatosPedido([new DatosLineaPedido($clasificado, 1, 50)], [formulaValidada([$clasificado->productoId])])))->toPermitir()
            ->and(motorDeReglas()->camposPublicosPermitidos($clasificado))->not->toBe([]);
    });
});

// --- R01 · control especial -------------------------------------------------

describe('R01: control especial nunca se publica ni se vende por la web', function () {
    it('niega publicar, exhibir en cualquier vitrina, agregar al carrito y confirmar un pedido', function () {
        $controlado = datosDelProducto(CondicionVenta::ControlEspecial);

        expect(motorDeReglas()->puedePublicarse($controlado))->toNegarPor('R01')
            ->and(motorDeReglas()->puedeAgregarseAlCarrito($controlado, 1, 50))->toNegarPor('R01')
            ->and(confirmar(new DatosPedido([new DatosLineaPedido($controlado, 1, 50)], [formulaValidada([$controlado->productoId])])))->toNegarPor('R01')
            ->and(motorDeReglas()->camposPublicosPermitidos($controlado))->toBe([]);

        foreach (Vitrina::cases() as $vitrina) {
            expect(motorDeReglas()->puedeExhibirseEn($controlado, $vitrina))->toNegarPor('R01');
        }
    });

    it('permite publicar y vender un medicamento de venta libre, uno bajo fórmula y uno no farmacéutico', function (DatosProducto $producto) {
        expect(motorDeReglas()->puedePublicarse($producto))->toPermitir()
            ->and(motorDeReglas()->puedeAgregarseAlCarrito($producto, 1, 5))->toPermitir();
    })->with([
        'venta libre' => fn () => datosDelProducto(CondicionVenta::VentaLibre),
        'bajo fórmula' => fn () => datosDelProducto(CondicionVenta::BajoFormula),
        'no farmacéutico' => fn () => datosNoFarmaceutico(),
    ]);
});

// --- R02 y R08 · fórmula validada y vigente ---------------------------------

describe('R02: bajo fórmula solo con una fórmula validada y vigente que lo respalde', function () {
    beforeEach(fn () => $this->linea = new DatosLineaPedido(datosDelProducto(CondicionVenta::BajoFormula, id: 7), 1, 10));

    it('permite la línea cuando una fórmula validada y vigente aprueba ese producto', function () {
        expect(confirmar(new DatosPedido([$this->linea], [formulaValidada([7])])))->toPermitir();
    });

    it('la niega sin fórmula, sin validar, o validada pero de otro producto', function (array $formulas) {
        expect(confirmar(new DatosPedido([$this->linea], $formulas)))->toNegarPor('R02');
    })->with([
        'sin fórmula' => [[]],
        'en validación' => [[new DatosFormula(EstadoFormula::EnValidacion, [7], new DateTimeImmutable('2026-12-31'))]],
        'rechazada' => [[new DatosFormula(EstadoFormula::Rechazada, [7], new DateTimeImmutable('2026-12-31'))]],
        'marcada vencida' => [[new DatosFormula(EstadoFormula::Vencida, [7], new DateTimeImmutable('2026-12-31'))]],
        'validada, pero de otro producto' => [[formulaValidada([8])]],
        // Una rechazada que sí lo incluye y una validada que no: ninguna lo respalda.
        'mezclando dos fórmulas' => [[new DatosFormula(EstadoFormula::Rechazada, [7], new DateTimeImmutable('2026-12-31')), formulaValidada([8])]],
    ]);

    it('R08: una fórmula validada cuya fecha ya pasó no respalda, aunque nadie la haya marcado vencida', function (string $vence) {
        expect(confirmar(new DatosPedido([$this->linea], [formulaValidada([7], $vence)])))->toNegarPor('R08');
    })->with([
        'venció ayer' => '2026-10-26 23:59',
        'vence justo ahora' => AHORA_DEL_MOTOR,
    ]);

    it('R08: si una vencida y otra vigente lo aprueban, vale la vigente', function () {
        expect(confirmar(new DatosPedido([$this->linea], [formulaValidada([7], '2026-01-01'), formulaValidada([7])])))->toPermitir();
    });

    it('no pide fórmula a lo de venta libre ni a lo no farmacéutico', function () {
        expect(confirmar(new DatosPedido([
            new DatosLineaPedido(datosDelProducto(CondicionVenta::VentaLibre, id: 1), 1, 5),
            new DatosLineaPedido(datosNoFarmaceutico(), 1, 5),
        ])))->toPermitir();
    });

    it('revisa cada línea, esté donde esté la que no tiene respaldo', function (bool $malaPrimero) {
        $buena = new DatosLineaPedido(datosDelProducto(CondicionVenta::VentaLibre, id: 1), 1, 5);
        $lineas = $malaPrimero ? [$this->linea, $buena] : [$buena, $this->linea];

        expect(confirmar(new DatosPedido($lineas)))->toNegarPor('R02');
    })->with(['la mala primero' => true, 'la mala al final' => false]);
});

// --- R12 · vida útil mínima -------------------------------------------------

it('R12: a un medicamento le deben quedar 30 días para venderse; a lo demás, uno', function () {
    expect(motorDeReglas()->diasMinimosDeVidaUtil(esMedicamento: true))->toBe(30)
        ->and(motorDeReglas()->diasMinimosDeVidaUtil(esMedicamento: false))->toBe(1);
});

// --- R03 · exhibición ------------------------------------------------------

describe('R03: un medicamento solo aparece en la búsqueda', function () {
    it('lo no farmacéutico se puede mostrar en :dataset', function (Vitrina $vitrina) {
        expect(motorDeReglas()->puedeExhibirseEn(datosNoFarmaceutico(), $vitrina))->toPermitir();
    })->with(Vitrina::cases());

    it('un medicamento no aparece fuera de la búsqueda', function (Vitrina $vitrina, CondicionVenta $condicion) {
        expect(motorDeReglas()->puedeExhibirseEn(datosDelProducto($condicion), $vitrina))->toNegarPor('R03');
    })->with(array_values(array_filter(Vitrina::cases(), fn (Vitrina $v): bool => $v !== Vitrina::Busqueda)))
        ->with([CondicionVenta::BajoFormula, CondicionVenta::VentaLibre]);

    it('un medicamento bajo fórmula o de venta libre sí aparece en la búsqueda', function (CondicionVenta $condicion) {
        expect(motorDeReglas()->puedeExhibirseEn(datosDelProducto($condicion), Vitrina::Busqueda))->toPermitir();
    })->with([CondicionVenta::BajoFormula, CondicionVenta::VentaLibre]);
});

// --- R04 · ficha pública ---------------------------------------------------

describe('R04: la ficha de un medicamento solo muestra los campos permitidos', function () {
    it('un medicamento muestra exactamente los ocho campos de la Res. 1896 de 2023, tomados del maestro', function (CondicionVenta $condicion) {
        expect(motorDeReglas()->camposPublicosPermitidos(datosDelProducto($condicion)))->toEqualCanonicalizing([
            'imagen_principal', 'principio_activo', 'concentracion', 'forma_farmaceutica',
            'nombre_comercial', 'presentacion_comercial', 'registro_sanitario', 'precio',
        ]);
    })->with([CondicionVenta::BajoFormula, CondicionVenta::VentaLibre]);

    it('un medicamento nunca muestra descripción, fotos adicionales ni los textos libres de productos', function () {
        expect(motorDeReglas()->camposPublicosPermitidos(datosDelProducto()))->not->toContain('descripcion')
            ->not->toContain('imagenes')
            ->not->toContain('nombre')
            ->not->toContain('marca')
            ->not->toContain('presentacion');
    });

    it('lo no farmacéutico sí admite descripción y varias fotos (RF06-04b)', function () {
        expect(motorDeReglas()->camposPublicosPermitidos(datosNoFarmaceutico()))->toContain('descripcion')->toContain('imagenes');
    });
});

// --- R05 · precio máximo regulado ------------------------------------------

describe('R05: el precio no supera el máximo regulado', function () {
    it('permite el precio igual al máximo, por debajo de él, o sin máximo', function (string $precio, ?string $maximo) {
        $producto = datosDelProducto(precio: $precio, maximo: $maximo);

        expect(motorDeReglas()->precioPermitido($producto))->toPermitir()
            ->and(motorDeReglas()->puedePublicarse($producto))->toPermitir();
    })->with([
        'igual' => ['85000.00', '85000'],
        'por debajo' => ['84999.99', '85000.00'],
        'sin máximo' => ['999999.00', null],
    ]);

    it('niega un precio que pasa el máximo por un centavo, al publicar, al agregar al carrito y al confirmar', function () {
        $caro = datosDelProducto(precio: '85000.01', maximo: '85000.00');

        expect(motorDeReglas()->precioPermitido($caro))->toNegarPor('R05')
            ->and(motorDeReglas()->puedePublicarse($caro))->toNegarPor('R05')
            ->and(motorDeReglas()->puedeAgregarseAlCarrito($caro, 1, 5))->toNegarPor('R05')
            ->and(confirmar(new DatosPedido([new DatosLineaPedido($caro, 1, 5)])))->toNegarPor('R05');
    });
});

// --- R06 · disponibilidad --------------------------------------------------

describe('R06: no se vende por encima de lo disponible', function () {
    it('permite llevarse justo lo que hay', function () {
        expect(motorDeReglas()->puedeAgregarseAlCarrito(datosDelProducto(), 5, 5))->toPermitir()
            ->and(confirmar(new DatosPedido([new DatosLineaPedido(datosDelProducto(), 5, 5)])))->toPermitir();
    });

    it('niega una unidad de más y una cantidad que no es positiva', function () {
        expect(motorDeReglas()->puedeAgregarseAlCarrito(datosDelProducto(), 6, 5))->toNegarPor('R06')
            ->and(motorDeReglas()->puedeAgregarseAlCarrito(datosDelProducto(), 0, 5))->toNegarPor('R06')
            ->and(motorDeReglas()->puedeAgregarseAlCarrito(datosDelProducto(), -1, 5))->toNegarPor('R06')
            ->and(confirmar(new DatosPedido([new DatosLineaPedido(datosDelProducto(), 6, 5)])))->toNegarPor('R06');
    });

    it('suma las líneas repetidas del mismo producto: dos de 3 con 5 disponibles no pasan', function () {
        $acetaminofen = datosDelProducto(id: 3);

        expect(confirmar(new DatosPedido([
            new DatosLineaPedido($acetaminofen, 3, 5),
            new DatosLineaPedido($acetaminofen, 3, 5),
        ])))->toNegarPor('R06')
            ->and(confirmar(new DatosPedido([
                new DatosLineaPedido($acetaminofen, 2, 5),
                new DatosLineaPedido($acetaminofen, 3, 5),
            ])))->toPermitir();
    });

    it('si dos líneas informan disponibles distintos, vale el menor', function () {
        $acetaminofen = datosDelProducto(id: 3);

        expect(confirmar(new DatosPedido([
            new DatosLineaPedido($acetaminofen, 2, 9),
            new DatosLineaPedido($acetaminofen, 2, 3),
        ])))->toNegarPor('R06');
    });

    it('un pedido vacío no se confirma', function () {
        expect(confirmar(new DatosPedido([])))->toNegarPor('PEDIDO_VACIO');
    });
});

it('ningún mensaje del motor dice para qué sirve un medicamento ni anuncia que hay controlados', function () {
    $mensajes = [
        motorDeReglas()->puedePublicarse(datosDelProducto(CondicionVenta::ControlEspecial))->mensaje,
        motorDeReglas()->puedeExhibirseEn(datosDelProducto(CondicionVenta::BajoFormula), Vitrina::Portada)->mensaje,
        motorDeReglas()->precioPermitido(datosDelProducto(precio: '2', maximo: '1'))->mensaje,
        motorDeReglas()->puedeAgregarseAlCarrito(datosDelProducto(), 2, 1)->mensaje,
        motorDeReglas()->puedeAgregarseAlCarrito(datosDelProducto(), 1, 0)->mensaje,
        confirmar(new DatosPedido([new DatosLineaPedido(datosDelProducto(CondicionVenta::BajoFormula), 1, 5)]))->mensaje,
        confirmar(new DatosPedido([new DatosLineaPedido(datosDelProducto(CondicionVenta::BajoFormula), 1, 5)], [formulaValidada([1], '2026-01-01')]))->mensaje,
    ];

    foreach ($mensajes as $mensaje) {
        expect(mb_strtolower($mensaje))->not->toMatch('/\b(sirve|para el|alivia|trata|dolor|fiebre|infecci|control especial|controlad)/u');
    }
});
