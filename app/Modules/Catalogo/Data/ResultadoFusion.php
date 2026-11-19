<?php

namespace App\Modules\Catalogo\Data;

use App\Modules\Catalogo\Models\CatalogoMaestro;

/** Cómo quedó una fusión de una referencia local con la del INVIMA (HU-03.6). */
final readonly class ResultadoFusion
{
    public const CLASIFICACION_TOMADA = 'tomada';

    public const CLASIFICACION_RESPETADA = 'respetada';

    /** La local no podía pasar su clasificación sin revisión (control especial): el regente la clasifica. */
    public const CLASIFICACION_PENDIENTE = 'pendiente';

    public function __construct(
        public CatalogoMaestro $invima,
        public ?int $productoMovido,
        public string $clasificacion,
    ) {}
}
