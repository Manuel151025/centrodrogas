<?php

namespace App\Modules\Catalogo\Exceptions;

use RuntimeException;

final class ArchivoInvimaInvalido extends RuntimeException
{
    public static function noSePuedeLeer(string $ruta): self
    {
        return new self("No se puede leer el archivo del INVIMA: {$ruta}.");
    }

    public static function vacio(): self
    {
        return new self('El archivo del INVIMA está vacío.');
    }

    public static function valorInesperado(int $linea, string $columna, string $valor): self
    {
        return new self('Línea '.$linea.': «'.mb_substr($valor, 0, 30)."» no es un valor que el INVIMA use en {$columna}. El archivo cambió de formato: no se importa nada hasta revisarlo.");
    }

    public static function sinPresentaciones(int $filasLeidas): self
    {
        return new self("De {$filasLeidas} filas no salió ninguna presentación para vender: el archivo no es el esperado. No se importa nada.");
    }

    /** @param array<string> $columnas */
    public static function faltanColumnas(array $columnas): self
    {
        return new self('El archivo no es el «Código Único de Medicamentos Vigentes» del INVIMA: le faltan las columnas '.implode(', ', $columnas).'.');
    }
}
