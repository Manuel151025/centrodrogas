<?php

declare(strict_types=1);

namespace App\Modules\Dispensacion;

use App\Modules\Dispensacion\Contracts\DatosLineaPedido;
use App\Modules\Dispensacion\Contracts\DatosPedido;
use App\Modules\Dispensacion\Contracts\DatosProducto;
use App\Modules\Dispensacion\Contracts\Veredicto;
use App\Modules\Dispensacion\Contracts\Vitrina;
use App\Modules\Shared\Enums\EstadoFormula;
use DateTimeImmutable;

/**
 * Las reglas normativas de la venta de medicamentos, en un solo lugar
 * (ADR-07, doc 03 §5). Puro: recibe datos, devuelve un veredicto; no toca la
 * base de datos, ni HTTP, ni el reloj: el "ahora" entra por parámetro.
 *
 * Cada regla está formulada para fallar del lado seguro: en la duda, prohíbe.
 * Hoy cubre R01–R06, la vigencia de R08, la vida útil mínima de R12 y que un
 * medicamento sin clasificar no se vende; las demás llegan con sus módulos.
 */
final class MotorReglasDispensacion
{
    /** Cada fórmula validada y cada pedido guardan con qué versión de las reglas se decidieron. */
    public const VERSION = '2026.11-r01-r06-vida-util-sin-clasificar';

    /** Decisión del regente (nov. 2026): a un medicamento le deben quedar 30 días para venderse. */
    private const DIAS_VIDA_UTIL_MEDICAMENTO = 30;

    /** Lo demás se vende hasta la víspera: el día del vencimiento ya no. */
    private const DIAS_VIDA_UTIL_NO_FARMACEUTICO = 1;

    /**
     * Los únicos campos que la ficha pública de un medicamento puede mostrar
     * (R04, Res. 1896 de 2023). Lista blanca: un campo nuevo queda fuera hasta
     * que alguien lo agregue aquí a conciencia. Los textos salen del maestro
     * INVIMA —la marca es su nombre comercial—, nunca de las columnas de texto
     * libre de `productos`, donde alguien podría escribir para qué sirve.
     */
    private const CAMPOS_FICHA_MEDICAMENTO = [
        'imagen_principal', 'principio_activo', 'concentracion', 'forma_farmaceutica',
        'nombre_comercial', 'presentacion_comercial', 'registro_sanitario', 'precio',
    ];

    /** Lo no farmacéutico no está sujeto a R04 (RF06-04b): admite descripción y más fotos. */
    private const CAMPOS_FICHA_NO_FARMACEUTICO = [
        'imagen_principal', 'imagenes', 'nombre', 'marca', 'presentacion', 'descripcion', 'precio',
    ];

    /**
     * R12, vida útil mínima: cuántos días le deben quedar a un lote, contando
     * desde el día de la venta hasta su vencimiento, para poder venderse o
     * recibirse. A un medicamento, los que fijó el regente: que el paciente
     * alcance a terminar su tratamiento. Inventario aplica el número; el
     * motor lo decide.
     */
    public function diasMinimosDeVidaUtil(bool $esMedicamento): int
    {
        return $esMedicamento ? self::DIAS_VIDA_UTIL_MEDICAMENTO : self::DIAS_VIDA_UTIL_NO_FARMACEUTICO;
    }

    /** R01, sin clasificar y R05: un producto se puede publicar en la tienda. */
    public function puedePublicarse(DatosProducto $producto): Veredicto
    {
        return $this->fueraDeLaVentaEnLinea($producto) ?? $this->precioPermitido($producto);
    }

    /**
     * R05: el precio no supera el precio máximo regulado, cuando existe. Se
     * revisa al publicar, al agregar al carrito y al confirmar: si el maestro
     * baja el máximo, un producto ya publicado no se puede seguir vendiendo
     * por encima.
     */
    public function precioPermitido(DatosProducto $producto): Veredicto
    {
        $maximo = $producto->precioMaximoRegulado;

        if ($maximo !== null && $producto->precio->superaA($maximo)) {
            return Veredicto::negar('R05', "El precio ({$producto->precio->enTexto()}) supera el precio máximo regulado ({$maximo->enTexto()}).");
        }

        return Veredicto::permitir();
    }

    /**
     * R01 y R03: dónde se le puede mostrar un producto.
     *
     * Un medicamento, de cualquier condición, solo aparece en la búsqueda.
     * Bajo fórmula es la norma (R03). Venta libre es decisión del propietario
     * para las categorías, y del lado seguro para portada, destacados,
     * promociones, recomendados y equivalentes mientras la publicidad de
     * medicamentos de venta libre no tenga revisión legal (doc 03 §6.4).
     */
    public function puedeExhibirseEn(DatosProducto $producto, Vitrina $vitrina): Veredicto
    {
        if ($negado = $this->fueraDeLaVentaEnLinea($producto)) {
            return $negado;
        }

        if ($producto->esMedicamento && $vitrina !== Vitrina::Busqueda) {
            return Veredicto::negar('R03', 'Este producto solo aparece cuando se busca por su nombre.');
        }

        return Veredicto::permitir();
    }

    /**
     * R04: los campos que la ficha pública de este producto puede mostrar. Un
     * producto de control especial (R01) o sin clasificar no tiene ficha pública.
     *
     * @return list<string>
     */
    public function camposPublicosPermitidos(DatosProducto $producto): array
    {
        if ($this->fueraDeLaVentaEnLinea($producto) !== null) {
            return [];
        }

        return $producto->esMedicamento ? self::CAMPOS_FICHA_MEDICAMENTO : self::CAMPOS_FICHA_NO_FARMACEUTICO;
    }

    /** R01, sin clasificar, R05 y R06: se pueden agregar estas unidades al carrito web. */
    public function puedeAgregarseAlCarrito(DatosProducto $producto, int $cantidad, int $disponible): Veredicto
    {
        return $this->fueraDeLaVentaEnLinea($producto)
            ?? $this->negacion($this->precioPermitido($producto))
            ?? $this->r06($cantidad, $disponible);
    }

    /**
     * El pedido web se puede confirmar: R01, sin clasificar, R02 (con la
     * vigencia de R08) y R05 por línea, y R06 por producto, sumando las líneas repetidas. Si algo
     * no pasa, el veredicto es el de la primera regla que falla.
     */
    public function puedeConfirmarsePedido(DatosPedido $pedido, DateTimeImmutable $ahora): Veredicto
    {
        if ($pedido->lineas === []) {
            return Veredicto::negar('PEDIDO_VACIO', 'El pedido no tiene productos.');
        }

        foreach ($pedido->lineas as $linea) {
            $negado = $this->fueraDeLaVentaEnLinea($linea->producto)
                ?? $this->r02($linea, $pedido, $ahora)
                ?? $this->negacion($this->precioPermitido($linea->producto));

            if ($negado !== null) {
                return $negado;
            }
        }

        foreach ($this->unidadesPorProducto($pedido) as [$cantidad, $disponible]) {
            if ($negado = $this->negacion($this->r06($cantidad, $disponible))) {
                return $negado;
            }
        }

        return Veredicto::permitir();
    }

    /**
     * Lo que nunca se publica ni se vende por la web, sea cual sea el resto:
     * control especial (R01) y lo que el regente todavía no ha clasificado.
     */
    private function fueraDeLaVentaEnLinea(DatosProducto $producto): ?Veredicto
    {
        return $this->r01($producto) ?? $this->sinClasificar($producto);
    }

    /**
     * Decisión del propietario (HU-03.1): el maestro del INVIMA no dice qué es
     * de control especial, así que lo que llega sin clasificar puede serlo
     * (fentanilo, morfina, clonazepam…). Hasta que el regente lo clasifique,
     * no se vende ni se publica, como si lo fuera.
     */
    private function sinClasificar(DatosProducto $producto): ?Veredicto
    {
        if (! $producto->clasificado) {
            return Veredicto::negar('SIN_CLASIFICAR', 'Este producto todavía no está disponible para la venta en línea.');
        }

        return null;
    }

    /** R01: control especial nunca se publica ni se vende por el canal web (Res. 1478 de 2006). */
    private function r01(DatosProducto $producto): ?Veredicto
    {
        if ($producto->condicionVenta->esControlEspecial()) {
            return Veredicto::negar('R01', 'Este producto no está disponible para la venta en línea.');
        }

        return null;
    }

    /**
     * R02 (y la vigencia de R08): una línea que requiere fórmula necesita UNA
     * fórmula del pedido que esté validada, vigente en `$ahora` y que incluya
     * ese producto. No basta con que haya alguna fórmula validada, ni con que
     * el producto aparezca en otra.
     */
    private function r02(DatosLineaPedido $linea, DatosPedido $pedido, DateTimeImmutable $ahora): ?Veredicto
    {
        if (! $linea->producto->condicionVenta->requiereFormula()) {
            return null;
        }

        $vencida = false;
        foreach ($pedido->formulas as $formula) {
            if ($formula->estado !== EstadoFormula::Validada || ! in_array($linea->producto->productoId, $formula->productosAprobados, true)) {
                continue;
            }

            if ($formula->venceAt > $ahora) {
                return null;
            }

            $vencida = true;
        }

        return $vencida
            ? Veredicto::negar('R08', 'La fórmula médica de este producto está vencida: hay que cargar una vigente.')
            : Veredicto::negar('R02', 'Este medicamento requiere fórmula médica validada por nuestro regente para completar la compra.');
    }

    /** R06: hay unidades vendibles suficientes. */
    private function r06(int $cantidad, int $disponible): Veredicto
    {
        if ($cantidad <= 0) {
            return Veredicto::negar('R06', 'La cantidad tiene que ser de al menos una unidad.');
        }

        if ($cantidad > $disponible) {
            return Veredicto::negar('R06', $disponible > 0
                ? "No hay unidades suficientes: quedan {$disponible} disponibles."
                : 'No hay unidades disponibles.');
        }

        return Veredicto::permitir();
    }

    /**
     * Las unidades pedidas de cada producto, sumando sus líneas, frente a lo
     * disponible. Si dos líneas informan disponibles distintos, vale el menor.
     *
     * @return array<int, array{int, int}> [producto_id => [cantidad, disponible]]
     */
    private function unidadesPorProducto(DatosPedido $pedido): array
    {
        $porProducto = [];

        foreach ($pedido->lineas as $linea) {
            $id = $linea->producto->productoId;
            [$cantidad, $disponible] = $porProducto[$id] ?? [0, $linea->disponible];
            $porProducto[$id] = [$cantidad + $linea->cantidad, min($disponible, $linea->disponible)];
        }

        return $porProducto;
    }

    private function negacion(Veredicto $veredicto): ?Veredicto
    {
        return $veredicto->permitido ? null : $veredicto;
    }
}
