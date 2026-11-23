<?php

namespace App\Modules\Catalogo\Importacion;

use App\Modules\Catalogo\Consultas\DatosParaElMotor;
use App\Modules\Catalogo\Consultas\MedicamentosParecidos;
use App\Modules\Catalogo\Consultas\TextoDeBusqueda;
use App\Modules\Catalogo\Enums\AccionDeFila;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Dispensacion\MotorReglasDispensacion;
use App\Modules\Shared\Valores\Pesos;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Decide qué haría cada fila de una lista (HU-05.2, RF05-03): empareja con
 * lo que ya existe y nunca deja entrar un medicamento por la puerta de los no
 * farmacéuticos (riesgo S3-1).
 *
 * El orden:
 * 1. **El código de barras aprendido** (HU-03.4) manda: si es de un producto,
 *    la fila es ese producto; si es de un medicamento del maestro, ese.
 * 2. **El CUM** busca en el maestro: el del INVIMA y las referencias locales
 *    de la droguería, que guardan el CUM real en `cum_invima` (HU-03.6). Si
 *    el código y el CUM dicen cosas distintas, es un error: no se adivina.
 * 3. Con un medicamento del maestro: si la droguería ya lo vende, es un
 *    duplicado (`actualizar` o `sin_cambios`); si no, `activar`. El precio
 *    pasa por R05 en el motor; una referencia local por fusionar es un error,
 *    como al activarla en el panel.
 * 4. Sin maestro: un no farmacéutico con el mismo nombre, marca y
 *    presentación es un duplicado. Si no lo hay, va a `revisar` si se parece
 *    a un medicamento por cualquiera de estas razones, y solo se crea si no:
 *    - comparte una palabra distintiva con un medicamento (MedicamentosParecidos);
 *    - una de sus palabras es el comienzo de la de un medicamento
 *      («ACETAMINOF», «IBUPROFEN»: las listas abrevian);
 *    - trae una dosis («500 MG», «5 MG/ML») o una forma abreviada («TAB», «JBE»);
 *    - la lista dice que es un medicamento (categoría «Medicamentos»).
 *    El propietario decidió que vaya a revisión aunque sean muchas
 *    (22-11-2026): la importación nunca confirma que algo no es un
 *    medicamento.
 * 5. **Dos filas del mismo producto** en el archivo: la segunda es un error.
 *    Si no, el resultado dependería del orden.
 *
 * No escribe nada: el análisis (AnalizarListaJob) guarda lo que decide, y la
 * importación (HU-05.3) lo hace con las acciones del panel.
 */
final class ClasificadorDeFilas
{
    /** Formas farmacéuticas como las abrevian las listas (en mayúsculas y sin tildes). */
    public const FORMAS_ABREVIADAS = [
        'TAB', 'TABS', 'TBS', 'TABL', 'COMP', 'CAP', 'CAPS', 'CAPSULA', 'CAPSULAS', 'GRAG', 'JBE', 'JARABE',
        'SUSP', 'SUSPENSION', 'AMP', 'AMPOLLA', 'AMPOLLAS', 'INY', 'INYECTABLE', 'GTS', 'GOTAS', 'UNG',
        'UNGUENTO', 'OVULO', 'OVULOS', 'SUPOSITORIO', 'SUPOSITORIOS', 'VIAL',
    ];

    /** Una dosis: 500 MG, 0,5 MCG, 1.000 UI, 5 MG/ML. */
    private const DOSIS = '/\b\d+([.,]\d+)?\s*(MG|MCG|UG|UI|U\.I\.)\b|\bMG\s*\/\s*ML\b/i';

    /** Las palabras más cortas que esto no se comparan por su comienzo: demasiadas coincidencias. */
    private const PREFIJO_MINIMO = 5;

    /** @var array<string, int> producto, maestro o nombre nuevo => número de la primera fila que lo trajo */
    private array $vistos = [];

    /** @var array<string, list<array{id: int, cum: string, nombre: string, principio_activo: string}>> */
    private array $memoria = [];

    public function __construct(
        private readonly MedicamentosParecidos $parecidos,
        private readonly MotorReglasDispensacion $motor,
    ) {}

    /**
     * Lo que ya trajeron las filas guardadas (de un tramo anterior, o de las
     * demás filas al resolver una en revisión).
     *
     * @param  array<string, int>  $claves  como las arma claveDe()
     */
    public function recordar(array $claves): void
    {
        $this->vistos += $claves;
    }

    /**
     * La clave con la que se reconoce que dos filas son el mismo producto.
     *
     * @param  array<string, string|null>  $valores
     */
    public static function claveDe(?int $productoId, ?int $maestroId, array $valores): ?string
    {
        return match (true) {
            $productoId !== null => "producto:{$productoId}",
            $maestroId !== null => "maestro:{$maestroId}",
            ($valores['nombre'] ?? null) !== null => 'nuevo:'.InterpreteDeFilas::normalizado(($valores['nombre'] ?? '').'|'.($valores['marca'] ?? '').'|'.($valores['presentacion'] ?? '')),
            default => null,
        };
    }

    public function clasificar(FilaDeLista $fila): FilaClasificada
    {
        if ($fila->tieneErrores()) {
            return FilaClasificada::error($fila, $fila->errores);
        }

        $codigo = $fila->valor(CampoDeLista::CodigoBarras);
        $cum = $fila->valor(CampoDeLista::Cum);
        $precio = (string) $fila->valor(CampoDeLista::Precio);

        $asociado = $codigo === null ? null : CodigoBarras::query()->where('codigo', $codigo)->first();
        $porCum = null;
        if ($cum !== null) {
            try {
                $porCum = $this->maestroPorCum($cum);
            } catch (InvalidArgumentException $error) {
                return FilaClasificada::error($fila, ['cum' => $error->getMessage()]);
            }
        }

        // 1. El código aprendido de un producto.
        if ($asociado?->producto_id !== null) {
            $producto = Producto::withTrashed()->find($asociado->producto_id);
            if ($producto === null || $producto->trashed()) {
                return FilaClasificada::error($fila, ['codigo_barras' => 'El código es de «'.($producto?->nombre ?? 'otro producto').'», que se retiró del catálogo. Si ahora es de otro producto, quiten el código en «Códigos de barras».']);
            }
            if ($porCum !== null && $producto->catalogo_maestro_id !== $porCum->id) {
                return FilaClasificada::error($fila, ['codigo_barras' => "El código de barras es de «{$producto->nombre}» y el CUM es de «{$porCum->nombre_comercial}»: revise cuál está mal."]);
            }

            return $this->duplicado($fila, $producto, $precio);
        }

        // 2. El código aprendido de un medicamento, o el CUM.
        $maestro = $porCum;
        if ($asociado?->catalogo_maestro_id !== null) {
            $delCodigo = CatalogoMaestro::query()->find($asociado->catalogo_maestro_id);
            if ($delCodigo === null) {
                return FilaClasificada::error($fila, ['codigo_barras' => 'El código es de un medicamento que ya no está en el maestro de esta droguería.']);
            }
            if ($porCum !== null && $porCum->id !== $delCodigo->id) {
                return FilaClasificada::error($fila, ['codigo_barras' => "El código de barras es de «{$delCodigo->nombre_comercial}» y el CUM es de «{$porCum->nombre_comercial}»: revise cuál está mal."]);
            }
            $maestro = $delCodigo;
        }

        // 3. Un medicamento del maestro.
        if ($maestro !== null) {
            return $this->conMaestro($fila, $maestro);
        }

        // 4. Sin maestro: un no farmacéutico, o algo para revisar.
        $nombre = $fila->valor(CampoDeLista::Nombre);
        if ($nombre === null) {
            return FilaClasificada::error($fila, ['nombre' => 'Sin CUM ni código conocido, hace falta el nombre para crear el producto.']);
        }
        $marca = $fila->valor(CampoDeLista::Marca);
        $presentacion = $fila->valor(CampoDeLista::Presentacion);

        $existente = Producto::query()->noFarmaceuticos()
            ->where('nombre', $nombre)
            ->when($marca === null, fn ($q) => $q->whereNull('marca'), fn ($q) => $q->where('marca', $marca))
            ->when($presentacion === null, fn ($q) => $q->whereNull('presentacion'), fn ($q) => $q->where('presentacion', $presentacion))
            ->first();
        if ($existente !== null) {
            return $this->duplicado($fila, $existente, $precio);
        }

        if (($repetida = $this->repetida((string) self::claveDe(null, null, $fila->valores), $fila)) !== null) {
            return $repetida;
        }

        [$parecidos, $motivo] = $this->porQueRevisar($fila, $nombre, $marca, $presentacion);
        if ($motivo !== null) {
            return FilaClasificada::de($fila, AccionDeFila::Revisar, parecidos: $parecidos, motivo: $motivo);
        }

        if ($fila->categoriaId === null) {
            return FilaClasificada::error($fila, ['categoria' => 'Falta la categoría: asigne la columna o elija una categoría para las filas que no traen la suya.']);
        }

        return FilaClasificada::de($fila, AccionDeFila::Crear);
    }

    /**
     * El medicamento de un CUM: el del INVIMA, o la referencia local de la
     * droguería que guarda ese CUM. Si están las dos, la local tiene que
     * fusionarse primero (HU-03.6): si no, quedarían dos productos.
     *
     * @throws InvalidArgumentException con un mensaje para la persona
     */
    public function maestroPorCum(string $cum): CatalogoMaestro
    {
        $delInvima = CatalogoMaestro::query()->where('cum', $cum)->first();
        $local = CatalogoMaestro::query()->where('origen', CatalogoMaestro::ORIGEN_LOCAL)->where('cum_invima', $cum)->first();

        if ($local !== null && $delInvima !== null) {
            throw new InvalidArgumentException("Hay una referencia local con el CUM {$cum} que el INVIMA ya trae: el regente tiene que fusionarla antes de importar esta fila.");
        }

        return $local ?? $delInvima
            ?? throw new InvalidArgumentException("El CUM {$cum} no está en el maestro del INVIMA ni en las referencias locales. Si es un medicamento nuevo, el regente puede crear la referencia local.");
    }

    /**
     * Una fila que es un medicamento del maestro: lo encontró el código o el
     * CUM, o el administrador lo eligió al revisarla. Si la droguería ya lo
     * vende, es un duplicado; si no, se activa.
     */
    public function conMaestro(FilaDeLista $fila, CatalogoMaestro $maestro): FilaClasificada
    {
        $precio = (string) $fila->valor(CampoDeLista::Precio);
        if ($maestro->pendienteDeFusion()) {
            return FilaClasificada::error($fila, ['fila' => "«{$maestro->nombre_comercial}» es una referencia local que el INVIMA ya trae: el regente tiene que fusionarla antes."]);
        }
        if (($error = $this->superaElMaximo($maestro, $precio)) !== null) {
            return FilaClasificada::error($fila, ['precio' => $error]);
        }
        $producto = Producto::query()->where('catalogo_maestro_id', $maestro->id)->first();
        if ($producto !== null) {
            return $this->duplicado($fila, $producto, $precio);
        }
        if (($repetida = $this->repetida((string) self::claveDe(null, $maestro->id, []), $fila)) !== null) {
            return $repetida;
        }

        return FilaClasificada::de($fila, AccionDeFila::Activar, maestroId: $maestro->id);
    }

    /**
     * Por qué una fila sin maestro se parece a un medicamento, y a cuáles.
     *
     * @return array{0: list<array{id: int, cum: string, nombre: string, principio_activo: string}>, 1: string|null}
     */
    private function porQueRevisar(FilaDeLista $fila, string $nombre, ?string $marca, ?string $presentacion): array
    {
        $texto = "{$nombre} {$marca} {$presentacion}";
        $exactos = $this->memorizar('exactos:'.$texto, fn () => $this->parecidos->a($nombre, $marca, $presentacion)->all());
        if ($exactos !== []) {
            return [$exactos, 'Se parece a medicamentos del INVIMA.'];
        }

        $porComienzo = $this->memorizar('comienzo:'.$texto, fn () => $this->porComienzo($texto));
        if ($porComienzo !== []) {
            return [$porComienzo, 'Una palabra parece el comienzo del nombre de un medicamento.'];
        }

        if (preg_match(self::DOSIS, InterpreteDeFilas::normalizado($texto), $dosis) === 1) {
            return [[], 'Trae una dosis ('.mb_strtoupper(trim($dosis[0])).'), como un medicamento.'];
        }
        if (array_intersect(TextoDeBusqueda::palabras($texto), self::FORMAS_ABREVIADAS) !== []) {
            return [[], 'Trae una forma farmacéutica (tabletas, jarabe, ampollas…), como un medicamento.'];
        }
        if ($fila->categoriaDiceMedicamento) {
            return [[], 'La lista dice que es un medicamento, pero no trae un CUM ni un código que el maestro conozca.'];
        }

        return [[], null];
    }

    /**
     * Medicamentos con una palabra que empieza por una de la fila: las listas
     * abrevian («ACETAMINOF 500», «IBUPROFEN»). El índice resuelve el LIKE con
     * prefijo por su clave.
     *
     * @return list<array{id: int, cum: string, nombre: string, principio_activo: string}>
     */
    private function porComienzo(string $texto): array
    {
        $palabras = array_values(array_filter(
            MedicamentosParecidos::distintivas($texto),
            fn (string $palabra): bool => strlen($palabra) >= self::PREFIJO_MINIMO,
        ));
        if ($palabras === []) {
            return [];
        }

        $ids = DB::table('maestro_palabras')
            ->where('en_nombre', true)
            ->where(function ($q) use ($palabras): void {
                foreach ($palabras as $palabra) {
                    $q->orWhere(fn ($o) => $o->where('palabra', 'like', addcslashes($palabra, '%_\\').'%')->where('palabra', '!=', $palabra));
                }
            })
            ->limit(MedicamentosParecidos::LIMITE * 10)
            ->pluck('catalogo_maestro_id')
            ->unique()
            ->all();

        // Con el scope del maestro: lo de otras droguerías y lo fusionado no se muestra.
        return CatalogoMaestro::query()->whereKey($ids)->orderBy('nombre_comercial')->limit(MedicamentosParecidos::LIMITE)->get()
            ->map(fn (CatalogoMaestro $m): array => self::parecido($m))->values()->all();
    }

    /**
     * @param  callable(): list<mixed>  $calcular
     * @return list<array{id: int, cum: string, nombre: string, principio_activo: string}>
     */
    private function memorizar(string $clave, callable $calcular): array
    {
        $clave = InterpreteDeFilas::normalizado($clave);
        if (! array_key_exists($clave, $this->memoria)) {
            $this->memoria[$clave] = array_values(array_map(
                fn (mixed $m): array => $m instanceof CatalogoMaestro ? self::parecido($m) : $m,
                $calcular(),
            ));
        }

        return $this->memoria[$clave];
    }

    /** @return array{id: int, cum: string, nombre: string, principio_activo: string} */
    private static function parecido(CatalogoMaestro $m): array
    {
        return ['id' => $m->id, 'cum' => $m->cum_invima ?? $m->cum, 'nombre' => $m->nombre_comercial, 'principio_activo' => (string) $m->principio_activo];
    }

    /**
     * Un producto que ya existe: cambia el precio, o no hay nada que hacer.
     * R05 de un medicamento ya se revisó en conMaestro; al importar, además,
     * lo vuelve a exigir CambiarPrecio.
     */
    private function duplicado(FilaDeLista $fila, Producto $producto, string $precio): FilaClasificada
    {
        if (($repetida = $this->repetida((string) self::claveDe($producto->id, null, []), $fila)) !== null) {
            return $repetida;
        }
        $actual = Pesos::desde((string) $producto->precio)->enTexto();

        return FilaClasificada::de(
            $fila,
            $actual === $precio ? AccionDeFila::SinCambios : AccionDeFila::Actualizar,
            maestroId: $producto->catalogo_maestro_id,
            productoId: $producto->id,
            precioActual: $actual,
        );
    }

    /** La segunda fila del mismo producto es un error: si no, ganaría la que se lea de último. */
    private function repetida(string $clave, FilaDeLista $fila): ?FilaClasificada
    {
        if (isset($this->vistos[$clave])) {
            return FilaClasificada::error($fila, ['fila' => "Es el mismo producto de la fila {$this->vistos[$clave]}: deje una sola."]);
        }
        $this->vistos[$clave] = $fila->numero;

        return null;
    }

    /** R05, preguntado al motor: la regla vive allí y solo allí. */
    private function superaElMaximo(CatalogoMaestro $maestro, string $precio): ?string
    {
        $veredicto = $this->motor->precioPermitido(DatosParaElMotor::deMaestro($maestro, $precio));

        return $veredicto->permitido ? null
            : 'El precio ('.Pesos::desde($precio)->paraLeer().') supera el precio máximo regulado de este medicamento ('.Pesos::desde((string) $maestro->precio_maximo_regulado)->paraLeer().').';
    }
}
