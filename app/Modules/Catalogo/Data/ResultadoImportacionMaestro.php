<?php

namespace App\Modules\Catalogo\Data;

final readonly class ResultadoImportacionMaestro
{
    /** @param list<array{linea: int, motivo: string}> $omitidas */
    public function __construct(
        public int $filasLeidas,
        public int $presentaciones,
        public int $creadas,
        public int $actualizadas,
        public int $sinCambios,
        public int $vuelvenAClasificar,
        public int $excluidas,
        public array $omitidas,
        public int $estadosCambiados = 0,
        public int $ausentes = 0,
        public bool $archivoCortado = false,
        public int $fusionesPropuestas = 0,
    ) {}
}
