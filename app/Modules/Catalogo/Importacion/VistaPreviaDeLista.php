<?php

namespace App\Modules\Catalogo\Importacion;

/**
 * Lo que se muestra antes de confirmar una importación (HU-05.1, RF05-02):
 * las primeras filas con datos, ya interpretadas, con sus errores.
 */
final readonly class VistaPreviaDeLista
{
    public const FILAS = 20;

    /**
     * @param  list<FilaDeLista>  $filas
     * @param  bool  $hayMas  si la lista sigue después de estas filas
     */
    public function __construct(
        public array $filas,
        public bool $hayMas,
    ) {}

    public function conErrores(): int
    {
        return count(array_filter($this->filas, fn (FilaDeLista $fila): bool => $fila->tieneErrores()));
    }
}
