<?php

namespace App\Modules\Catalogo\Importacion;

use App\Modules\Catalogo\Actions\CrearProductoNoFarmaceutico;
use App\Modules\Catalogo\Data\CumYRegistro;
use App\Modules\Catalogo\Data\Gtin;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Convierte las celdas de una fila en los datos de un producto y marca lo que
 * está mal, celda por celda (HU-05.1). No consulta la base: lo que existe (el
 * maestro, los productos, los códigos aprendidos) lo decide HU-05.2.
 *
 * La categoría solo sirve para los productos no farmacéuticos. Una celda que
 * diga «Medicamentos» no es un error (las listas de otros sistemas la traen):
 * la fila toma la categoría por defecto, como si no dijera nada, y queda
 * marcada. La marca no la vuelve medicamento (eso lo decide el maestro), pero
 * si el maestro no la reconoce, va a revisión en vez de crearse (S3-1).
 */
final class InterpreteDeFilas
{
    /**
     * @param  array<string, int>  $mapeo  CampoDeLista::value => índice de columna (desde 0)
     * @param  array<string, int>  $categorias  nombre normalizado => id, las elegibles para un no farmacéutico
     * @param  int|null  $categoriaPorDefecto  para las filas sin categoría en el archivo
     */
    public function __construct(
        private readonly array $mapeo,
        private readonly array $categorias,
        private readonly ?int $categoriaPorDefecto,
    ) {}

    /**
     * @param  list<string|int|float>  $celdas  como las da LectorDeListas
     * @return FilaDeLista|null null si la fila no trae nada en las columnas asignadas
     */
    public function interpretar(int $numero, array $celdas): ?FilaDeLista
    {
        $crudos = [];
        $originales = [];
        foreach ($this->mapeo as $campo => $columna) {
            $crudo = $celdas[$columna] ?? '';
            $crudos[$campo] = is_string($crudo) ? self::limpio($crudo) : $crudo;
            $originales[$campo] = self::limpio(LectorDeListas::comoTexto($crudo));
        }
        if (implode('', $originales) === '') {
            return null;
        }

        $valores = [];
        $errores = [];
        foreach (CampoDeLista::cases() as $campo) {
            $crudo = $crudos[$campo->value] ?? '';
            if ($crudo === '') {
                $valores[$campo->value] = null;

                continue;
            }
            try {
                $valores[$campo->value] = $this->normalizar($campo, $crudo);
            } catch (InvalidArgumentException $error) {
                $valores[$campo->value] = null;
                $errores[$campo->value] = $error->getMessage();
            }
        }

        $identificada = false;
        foreach (CampoDeLista::cases() as $campo) {
            if ($campo->identifica() && ($originales[$campo->value] ?? '') !== '') {
                $identificada = true;
            }
        }
        if (! $identificada) {
            $errores['fila'] = 'La fila no tiene código de barras, CUM ni nombre: no se sabe qué producto es.';
        }
        if (($originales[CampoDeLista::Precio->value] ?? '') === '') {
            $errores[CampoDeLista::Precio->value] ??= 'Falta el precio de venta.';
        }

        $categoria = $originales[CampoDeLista::Categoria->value] ?? '';
        $diceMedicamento = $categoria !== '' && self::esDeMedicamentos($categoria);
        $categoriaId = null;
        if ($categoria === '' || $diceMedicamento) {
            $categoriaId = $this->categoriaPorDefecto;
        } else {
            $categoriaId = $this->categorias[self::normalizado($categoria)] ?? null;
            if ($categoriaId === null) {
                $errores[CampoDeLista::Categoria->value] = "No hay una categoría «{$categoria}» para productos no farmacéuticos. Use una de las del panel; los medicamentos no llevan categoría.";
            }
        }

        return new FilaDeLista($numero, $valores, $originales, $errores, $categoriaId, $diceMedicamento);
    }

    /** «Medicamentos», «MEDICAMENTO», «medicamentos genéricos»…: la categoría oculta, que nunca se elige. */
    public static function esDeMedicamentos(string $categoria): bool
    {
        return str_starts_with(self::normalizado($categoria), 'medicamento');
    }

    /** @throws InvalidArgumentException */
    private function normalizar(CampoDeLista $campo, string|int|float $crudo): string
    {
        $texto = LectorDeListas::comoTexto($crudo);

        return match ($campo) {
            CampoDeLista::CodigoBarras => self::codigo($crudo),
            CampoDeLista::Cum => self::cum($texto),
            CampoDeLista::Nombre => self::texto($texto, CrearProductoNoFarmaceutico::LARGO_NOMBRE, 'El nombre'),
            CampoDeLista::Marca => self::texto($texto, CrearProductoNoFarmaceutico::LARGO_MARCA, 'La marca'),
            CampoDeLista::Presentacion => self::texto($texto, CrearProductoNoFarmaceutico::LARGO_PRESENTACION, 'La presentación'),
            CampoDeLista::Precio => is_string($crudo)
                ? PrecioDeLista::aTexto($crudo) ?? throw new InvalidArgumentException('Falta el precio de venta.')
                : PrecioDeLista::deNumero($crudo),
            CampoDeLista::Categoria => $texto,
        };
    }

    /** @throws InvalidArgumentException */
    private static function codigo(string|int|float $crudo): string
    {
        if (is_float($crudo)) {
            throw new InvalidArgumentException('Un código de barras no lleva decimales: revise la columna.');
        }
        $texto = (string) $crudo;
        // Excel guarda en notación científica un número largo y pierde las últimas cifras (7,70212E+12).
        if (preg_match('/^\d+([.,]\d+)?E\+?\d+$/i', $texto) === 1) {
            throw new InvalidArgumentException('Excel convirtió el código en notación científica y perdió cifras. Ponga esa columna como Texto en Excel y vuelva a exportar.');
        }

        return Gtin::desde($texto)->canonico;
    }

    /** @throws InvalidArgumentException */
    private static function cum(string $original): string
    {
        $cum = (string) preg_replace('/\s+/', '', $original);
        if (preg_match('/^\d{1,12}-\d{1,3}$/', $cum) !== 1) {
            throw new InvalidArgumentException('El CUM se escribe como expediente-consecutivo, por ejemplo 20077715-1.');
        }

        return CumYRegistro::cum($cum);
    }

    /** @throws InvalidArgumentException */
    private static function texto(string $original, int $largo, string $nombre): string
    {
        if (mb_strlen($original) > $largo) {
            throw new InvalidArgumentException("{$nombre} pasa de {$largo} caracteres.");
        }

        return $original;
    }

    /**
     * Sin caracteres de control y con los espacios seguidos reducidos a uno.
     * Un byte que no es UTF-8 válido se reemplaza antes: si no, preg_replace
     * devolvería null y la celda quedaría vacía sin aviso.
     */
    public static function limpio(string $valor): string
    {
        $valor = mb_scrub($valor, 'UTF-8');

        return trim((string) preg_replace(['/[\x00-\x1F\x7F]/u', '/\s+/u'], [' ', ' '], $valor));
    }

    /** Para comparar nombres de categorías y encabezados: sin tildes, en minúsculas. */
    public static function normalizado(string $valor): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/', ' ', Str::ascii(self::limpio($valor)))));
    }
}
