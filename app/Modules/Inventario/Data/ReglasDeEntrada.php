<?php

namespace App\Modules\Inventario\Data;

use App\Modules\Catalogo\Contracts\ProductoCatalogo;
use InvalidArgumentException;

/**
 * Lo que vale para todo lote que entra, por compra o por inventario inicial
 * (ADR-15, ADR-16), en un solo lugar: las dos actas lo preguntan antes, para
 * decir en qué renglón está el error, y RegistrarEntrada lo vuelve a exigir.
 */
final class ReglasDeEntrada
{
    /** Un vencimiento más lejano casi seguro es un año mal escrito (2072 por 2027). */
    public const MAX_ANIOS_DE_VIDA = 10;

    /** El costo por unidad en pesos, con hasta dos decimales. */
    public const COSTO = '/^\d{1,10}(\.\d{1,2})?$/';

    /**
     * Por qué un producto no tiene lotes por el sistema, o null si sí
     * (decisiones del propietario, 16 de noviembre de 2026): un medicamento
     * por clasificar (primero se sabe si exige nevera) y uno de control
     * especial (libro oficial, Res. 1478 de 2006, hasta M16).
     */
    public static function porQueNo(ProductoCatalogo $producto): ?string
    {
        if ($producto->esMedicamento && ! $producto->clasificado) {
            return 'Este medicamento está por clasificar: el regente lo clasifica primero, para saber si necesita nevera.';
        }
        if ($producto->condicionVenta->esControlEspecial()) {
            return 'Es de control especial: se maneja con el libro oficial, todavía no en el sistema.';
        }

        return null;
    }

    /** El número de lote se compara sin espacios sobrantes y sin distinguir mayúsculas. */
    public static function numeroLote(string $escrito): string
    {
        return mb_strtoupper(trim($escrito));
    }

    /**
     * El costo como se escribe («1850», «1850,50»), en la forma de la base;
     * null si viene vacío.
     *
     * @throws InvalidArgumentException si no es un valor en pesos
     */
    public static function costo(string $escrito): ?string
    {
        $costo = trim($escrito);
        if ($costo === '') {
            return null;
        }
        if (preg_match('/^\d+,\d{1,2}$/', $costo) === 1) {
            $costo = str_replace(',', '.', $costo);
        }
        if (preg_match(self::COSTO, $costo) !== 1) {
            throw new InvalidArgumentException('Escriba el costo por unidad en pesos, sin puntos de miles (por ejemplo, 1850 o 1850,50).');
        }

        return $costo;
    }
}
