<?php

namespace App\Modules\Catalogo\Importacion;

use App\Modules\Catalogo\Enums\AccionDeFila;

/**
 * Una fila con lo que haría al importarla (HU-05.2), lista para guardarse en
 * `importacion_filas`. `motivo`: por qué está para revisar.
 */
final readonly class FilaClasificada
{
    /**
     * @param  array<string, string>  $errores
     * @param  list<array{id: int, cum: string, nombre: string, principio_activo: string}>  $parecidos
     */
    private function __construct(
        public FilaDeLista $fila,
        public AccionDeFila $accion,
        public array $errores,
        public ?int $maestroId,
        public ?int $productoId,
        public ?string $precioActual,
        public array $parecidos,
        public ?string $motivo,
    ) {}

    /** @param list<array{id: int, cum: string, nombre: string, principio_activo: string}> $parecidos */
    public static function de(FilaDeLista $fila, AccionDeFila $accion, ?int $maestroId = null, ?int $productoId = null, ?string $precioActual = null, array $parecidos = [], ?string $motivo = null): self
    {
        return new self($fila, $accion, [], $maestroId, $productoId, $precioActual, $parecidos, $motivo);
    }

    /** @param array<string, string> $errores */
    public static function error(FilaDeLista $fila, array $errores): self
    {
        return new self($fila, AccionDeFila::Error, $errores, null, null, null, [], null);
    }
}
