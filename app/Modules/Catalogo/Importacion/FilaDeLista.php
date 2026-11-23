<?php

namespace App\Modules\Catalogo\Importacion;

/**
 * Una fila de la lista ya interpretada (HU-05.1): sus valores, en la forma
 * que guarda el sistema, y los errores por campo, con un mensaje para la
 * persona. Una fila con errores no se importa.
 *
 * Nada aquí dice que la fila sea un medicamento: eso lo decide HU-05.2 con
 * el maestro (CUM o código aprendido), nunca con una celda que la persona
 * escribe. `categoriaDiceMedicamento` solo sirve para lo contrario: una fila
 * que la lista llama medicamento y que el maestro no reconoce va a revisión,
 * nunca se crea sola (riesgo S3-1).
 */
final readonly class FilaDeLista
{
    /**
     * @param  int  $numero  el número de la fila en Excel
     * @param  array<string, string|null>  $valores  por CampoDeLista::value, ya normalizados
     * @param  array<string, string>  $originales  lo que decía cada celda, para mostrarlo
     * @param  array<string, string>  $errores  por CampoDeLista::value, o «fila» si es de toda la fila
     * @param  int|null  $categoriaId  la categoría que corresponde, si se encontró
     */
    public function __construct(
        public int $numero,
        public array $valores,
        public array $originales,
        public array $errores,
        public ?int $categoriaId,
        public bool $categoriaDiceMedicamento = false,
    ) {}

    public function valor(CampoDeLista $campo): ?string
    {
        return $this->valores[$campo->value] ?? null;
    }

    public function tieneErrores(): bool
    {
        return $this->errores !== [];
    }
}
