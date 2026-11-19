<?php

namespace App\Modules\Catalogo\Data;

/**
 * Lo que dejó la lectura del CSV del INVIMA: las presentaciones por CUM, que
 * se arman a medida que se recorren (una sola vez), cuántas son, las filas que
 * no se pudieron usar (con su línea y su motivo) y cuántas presentaciones se
 * excluyeron por ser de uso institucional o de venta prohibida.
 */
final readonly class LecturaCumInvima
{
    /**
     * @param  iterable<string, array<string, string|null>>  $presentaciones  por CUM
     * @param  list<array{linea: int, motivo: string}>  $omitidas
     */
    public function __construct(
        public iterable $presentaciones,
        public int $total,
        public array $omitidas,
        public int $excluidas,
        public int $filasLeidas,
        /** @var array<string, string> por qué no entró un CUM que sí está en el archivo (LectorCumInvima::AUSENTE_*, DATOS_INCOMPLETOS) */
        public array $motivosDeAusencia = [],
    ) {}
}
