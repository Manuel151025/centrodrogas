<?php

namespace App\Modules\Catalogo\Importacion;

/**
 * Una columna de la lista, como la ve la persona al asignarla (HU-05.1): su
 * letra de Excel, el encabezado y un valor de ejemplo de la primera fila con
 * datos.
 */
final readonly class ColumnaDeLista
{
    public function __construct(
        public int $indice,
        public string $encabezado,
        public string $ejemplo,
    ) {}

    public function letra(): string
    {
        return self::letraDe($this->indice);
    }

    /** 0 → A, 25 → Z, 26 → AA, como en Excel. */
    public static function letraDe(int $indice): string
    {
        $letra = '';
        for ($n = $indice + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letra = chr(65 + ($n - 1) % 26).$letra;
        }

        return $letra;
    }

    public function nombre(): string
    {
        return $this->encabezado === '' ? "Columna {$this->letra()}" : "{$this->letra()} · {$this->encabezado}";
    }
}
