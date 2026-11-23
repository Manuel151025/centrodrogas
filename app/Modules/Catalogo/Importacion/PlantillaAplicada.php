<?php

namespace App\Modules\Catalogo\Importacion;

/**
 * La plantilla de un proveedor puesta sobre un archivo nuevo (HU-05.5): el
 * mapeo de lo que se encontró por su encabezado y todo lo que hay que
 * señalar. No adivina: lo que falta, lo repetido, lo nuevo, lo que ya no
 * está y la hoja que no apareció los decide la persona.
 */
final readonly class PlantillaAplicada
{
    public const NO_ESTA = 'no_esta';

    public const REPETIDA = 'repetida';

    public const SIN_ENCABEZADO = 'sin_encabezado';

    /**
     * @param  list<ColumnaDeLista>  $columnas  las del archivo, ya leídas
     * @param  array<string, int>  $mapeo  CampoDeLista::value => índice de columna
     * @param  array<string, array{encabezado: string, motivo: string}>  $faltan  los datos que no se pudieron poner, y por qué
     * @param  list<string>  $nuevas  encabezados del archivo que la plantilla no conoce
     * @param  list<string>  $desaparecidas  encabezados de la plantilla, sin asignar, que el archivo ya no trae
     * @param  string|null  $hojaFalta  la hoja de la plantilla, si el libro ya no la trae
     * @param  string|null  $categoriaPerdida  la categoría por defecto que ya no se puede usar
     * @param  string|null  $aviso  por qué no se pudieron leer los encabezados
     */
    public function __construct(
        public string $proveedor,
        public string $hoja,
        public int $filaEncabezados,
        public array $columnas,
        public array $mapeo,
        public array $faltan,
        public array $nuevas,
        public array $desaparecidas,
        public ?string $hojaFalta,
        public ?int $categoriaId,
        public ?string $categoriaPerdida,
        public ?string $aviso,
    ) {}

    /**
     * Todo calza, con los mismos encabezados: se puede ir directo a la vista
     * previa. (Con `aviso` el mapeo viene vacío, así que tampoco.)
     */
    public function completa(): bool
    {
        return $this->mapeo !== [] && $this->faltan === [] && $this->nuevas === [] && $this->desaparecidas === []
            && $this->hojaFalta === null && $this->categoriaPerdida === null;
    }
}
