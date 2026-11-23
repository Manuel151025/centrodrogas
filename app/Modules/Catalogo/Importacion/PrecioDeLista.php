<?php

namespace App\Modules\Catalogo\Importacion;

use App\Modules\Catalogo\Data\PrecioEscrito;
use InvalidArgumentException;

/**
 * Un precio como viene en una lista de proveedor (HU-05.1, riesgo S3-5), al
 * texto decimal de `decimal(12,2)`. Como texto, nunca como float guardado
 * (regla 13).
 *
 * **Escrito** (un CSV, una celda de texto), se aceptan además de lo que acepta
 * el panel (PrecioEscrito):
 * - el signo y la sigla: «$ 12.500», «12500 COP»;
 * - el punto de miles colombiano: «12.500», «1.250.000», «12.500,50».
 * Lo ambiguo se rechaza en vez de adivinar: «12,500» puede ser doce mil
 * quinientos (coma de miles, en inglés) o doce con cincuenta.
 *
 * **Número de Excel** (una celda numérica, quizá calculada con una fórmula):
 * no pasa por la regla del punto de miles, que es para lo escrito. Se
 * redondea al centavo, como lo muestra Excel con formato de moneda (decisión
 * tomada al construirlo, 23-11-2026: un precio calculado de 10.373,4035 es
 * $ 10.373,40, no un error).
 */
final class PrecioDeLista
{
    private const CIFRAS_MAXIMAS = 10;

    /** @throws InvalidArgumentException con un mensaje para la persona */
    public static function aTexto(string $valor): ?string
    {
        $limpio = trim((string) preg_replace('/\s+|\$|COP/iu', '', $valor));
        if ($limpio === '') {
            return null;
        }

        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $limpio) === 1) {
            $limpio = str_replace(['.', ','], ['', '.'], $limpio);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+$/', $limpio) === 1) {
            throw new InvalidArgumentException("No se sabe si «{$valor}» lleva coma de miles o de decimales: escríbalo sin separador de miles (12500).");
        } elseif (preg_match('/^\d+,\d{1,2}$/', $limpio) === 1) {
            $limpio = str_replace(',', '.', $limpio);
        }

        if (preg_match('/^\d+(\.\d{1,2})?$/', $limpio) !== 1) {
            throw new InvalidArgumentException("«{$valor}» no es un precio en pesos.");
        }

        return self::enPesos($limpio);
    }

    /** @throws InvalidArgumentException */
    public static function deNumero(int|float $valor): string
    {
        if ($valor < 0) {
            throw new InvalidArgumentException('El precio no puede ser negativo.');
        }

        return self::enPesos(is_int($valor) ? (string) $valor : number_format($valor, 2, '.', ''));
    }

    /** @throws InvalidArgumentException */
    private static function enPesos(string $decimal): string
    {
        if (strlen(explode('.', $decimal)[0]) > self::CIFRAS_MAXIMAS) {
            throw new InvalidArgumentException('El precio tiene demasiadas cifras: ¿es otra columna, como un código?');
        }

        return PrecioEscrito::aTexto($decimal) ?? throw new InvalidArgumentException('Falta el precio de venta.');
    }
}
