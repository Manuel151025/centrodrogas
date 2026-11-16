<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Autorizacion\Firmante;
use App\Modules\Catalogo\Consultas\CategoriasParaProductos;
use App\Modules\Catalogo\Consultas\MedicamentosParecidos;
use App\Modules\Catalogo\Data\NuevoProductoNoFarmaceutico;
use App\Modules\Catalogo\Data\PrecioEscrito;
use App\Modules\Catalogo\Exceptions\ProductoRechazado;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Support\Auditoria\Bitacora;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * El administrador crea un producto que no es medicamento: pañales, aseo,
 * cosméticos, bebidas, dispositivos (HU-04.2, RF04-02).
 *
 * - Solo el administrador (productos.crear y precios.editar), exigido a quien
 *   firma, como al activar un medicamento.
 * - Nunca enlaza el maestro: un medicamento entra solo por HU-04.1 o HU-03.6
 *   (doc 03 §6.4, pendiente 2). Si el nombre, la marca o la presentación se
 *   parecen a medicamentos del maestro (MedicamentosParecidos), se detiene y
 *   los muestra (decisión del propietario: avisar, no bloquear, porque hay
 *   falsos parecidos). Sigue solo si quien firma confirmó ESOS medicamentos:
 *   recibe los CUM que confirmó, y cada parecido que se recalcula aquí tiene
 *   que estar entre ellos. Una confirmación no sirve para otro nombre, y la
 *   bitácora solo dice lo que de verdad se mostró.
 * - En una categoría activa de la droguería, nunca en «Medicamentos».
 * - Nace sin publicar y sin destacar: publicar es HU-04.5. Sin foto: la subida
 *   de imágenes va en su propio paso, con su revisión de seguridad.
 * - El slug sale del nombre y la marca; si otro producto vigente ya lo usa, se
 *   numera (-2, -3…). Los borrados no lo ocupan: lo garantiza la base con
 *   `slug_vigente` (doc 07 #14). Si otro toma el mismo slug en el mismo
 *   instante, el INSERT choca y se reintenta en una transacción nueva, que ya
 *   ve el slug del otro (tests/Concurrencia). OJO: llamada dentro de otra
 *   transacción (una carga masiva), el reintento leería la foto de la de
 *   afuera y chocaría de nuevo; esa carga tendrá que crear fuera de una
 *   transacción común o reservar los slugs antes.
 */
final class CrearProductoNoFarmaceutico
{
    public const LARGO_NOMBRE = 150;

    public const LARGO_MARCA = 100;

    public const LARGO_PRESENTACION = 150;

    /**
     * Con N creando el mismo nombre a la vez, el último pierde N − 1 veces:
     * alcanza para 5 a la vez (medido con 4 procesos en tests/Concurrencia).
     */
    private const INTENTOS_POR_SLUG = 5;

    public function __construct(
        private readonly MedicamentosParecidos $parecidosA,
        private readonly CategoriasParaProductos $categorias,
        private readonly Bitacora $bitacora,
        private readonly Firmante $firmante,
    ) {}

    /**
     * @param  list<string>  $cumsConfirmados  los medicamentos parecidos que se
     *                                         le mostraron y de los que confirmó
     *                                         que el producto no es ninguno
     */
    public function handle(NuevoProductoNoFarmaceutico $datos, int $userId, array $cumsConfirmados = []): Producto
    {
        $this->firmante->exigir($userId, 'Solo el administrador crea productos y les pone precio.', 'productos.crear', 'precios.editar');

        $nombre = $this->texto($datos->nombre, 'nombre', 'El nombre', self::LARGO_NOMBRE) ?? throw ProductoRechazado::datoInvalido('nombre', 'Escribe el nombre del producto.');
        $marca = $this->texto($datos->marca, 'marca', 'La marca', self::LARGO_MARCA);
        $presentacion = $this->texto($datos->presentacion, 'presentacion', 'La presentación', self::LARGO_PRESENTACION);
        $categoria = $this->categorias->buscar($datos->categoriaId) ?? throw ProductoRechazado::categoriaInvalida();

        try {
            $precio = PrecioEscrito::aTexto($datos->precio) ?? throw new InvalidArgumentException;
        } catch (InvalidArgumentException) {
            throw ProductoRechazado::precioInvalido();
        }

        $base = Str::slug(Str::limit($nombre.($marca === null ? '' : ' '.$marca), 150, ''));
        if ($base === '') {
            throw ProductoRechazado::datoInvalido('nombre', 'El nombre necesita letras o números.');
        }

        $parecidos = $this->parecidosA->a($nombre, $marca, $presentacion)->map(fn (CatalogoMaestro $m): array => [
            'cum' => $m->cum, 'nombre' => $m->nombre_comercial, 'principio_activo' => $m->principio_activo,
        ])->values()->all();

        if (array_diff(array_column($parecidos, 'cum'), $cumsConfirmados) !== []) {
            throw ProductoRechazado::pareceMedicamento($parecidos);
        }

        $atributos = [
            'nombre' => $nombre,
            'marca' => $marca,
            'presentacion' => $presentacion,
            'categoria_id' => $categoria->id,
            'precio' => $precio,
            'permite_domicilio' => $datos->permiteDomicilio,
            'publicado' => false,
            'destacable' => false,
            'created_by' => $userId,
        ];

        $despues = [
            'nombre' => $nombre,
            'marca' => $marca,
            'presentacion' => $presentacion,
            'categoria_id' => $categoria->id,
            'precio' => $precio,
            'permite_domicilio' => $datos->permiteDomicilio,
        ];
        if ($parecidos !== []) {
            // Lo que se le mostró y aun así confirmó que no es un medicamento.
            $despues['confirmo_que_no_es_medicamento'] = array_column($parecidos, 'cum');
        }

        for ($intento = 1; ; $intento++) {
            try {
                return DB::transaction(function () use ($atributos, $base, $despues, $userId): Producto {
                    $producto = (new Producto)->forceFill([...$atributos, 'slug' => $this->slugLibre($base)]);
                    $producto->save();

                    $this->bitacora->registrar('producto.creado', $userId, 'producto', $producto->id, despues: [...$despues, 'slug' => $producto->slug]);

                    return $producto->refresh();
                });
            } catch (UniqueConstraintViolationException $error) {
                // Otro tomó el mismo slug en ese instante: se busca el siguiente.
                // Es el único índice único que un producto sin maestro puede
                // chocar: (drogueria_id, id) no se repite y el del maestro
                // ignora los nulos.
                if ($intento >= self::INTENTOS_POR_SLUG) {
                    throw $error;
                }
            }
        }
    }

    /** Sin espacios de más; null si quedó vacío. */
    private function texto(?string $valor, string $campo, string $etiqueta, int $largo): ?string
    {
        $valor = trim((string) preg_replace('/\s+/u', ' ', (string) $valor));
        if ($valor === '') {
            return null;
        }
        if (mb_strlen($valor) > $largo) {
            throw ProductoRechazado::datoInvalido($campo, "{$etiqueta} puede tener hasta {$largo} caracteres.");
        }

        return $valor;
    }

    /**
     * El slug, o el primero numerado que ningún producto vigente use. Sobre
     * `slug_vigente`, que tiene índice y ya deja fuera los borrados (un slug
     * solo tiene letras, números y guiones: nada que escapar en el LIKE).
     */
    private function slugLibre(string $base): string
    {
        $usados = Producto::query()
            ->where('slug_vigente', 'like', $base.'%')
            ->pluck('slug_vigente')
            ->flip();

        if (! $usados->has($base)) {
            return $base;
        }

        for ($n = 2; $usados->has("{$base}-{$n}"); $n++);

        return "{$base}-{$n}";
    }
}
