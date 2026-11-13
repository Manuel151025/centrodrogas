<?php

namespace App\Modules\Catalogo\Data;

use App\Modules\Shared\Valores\Pesos;
use InvalidArgumentException;

/**
 * Un precio como lo escribe una persona en el panel, convertido al texto
 * decimal que guarda una columna decimal(12,2). El formato lo decide Pesos
 * (Shared), en un solo lugar; aquí solo se acepta además la coma decimal que
 * ofrece un teclado en español («12500,50»), nunca como separador de miles
 * («12,500» se rechaza). Como texto, nunca como float (regla 13).
 */
final class PrecioEscrito
{
    /**
     * @return string|null null si está vacío
     *
     * @throws InvalidArgumentException si no es un valor en pesos mayor que cero
     */
    public static function aTexto(?string $valor): ?string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return null;
        }

        if (preg_match('/^\d+,\d{1,2}\z/', $valor) === 1) {
            $valor = str_replace(',', '.', $valor);
        }

        $pesos = Pesos::desde($valor);

        if ($pesos->centavos === 0) {
            throw new InvalidArgumentException('El precio tiene que ser mayor que cero.');
        }

        return $pesos->enTexto();
    }
}
