<?php

namespace App\Modules\Catalogo\Contracts;

use DateTimeInterface;

/**
 * Lo que Catalogo responde sobre sus productos, para que los demás módulos
 * —Pedidos, Mostrador, Inventario— no importen sus modelos.
 *
 * Es una consulta interna, no la ficha pública: lo que la tienda puede
 * mostrar de un medicamento lo decide el motor (R04).
 */
interface ConsultaCatalogo
{
    /**
     * El producto de la droguería actual, o null si no existe en ella o está
     * borrado. Sin droguería actual lanza SinDrogueriaActual: falla cerrado.
     */
    public function producto(int $productoId): ?ProductoCatalogo;

    /**
     * Varios productos a la vez, para los listados (una consulta en vez de
     * una por producto). Los que no existen en la droguería actual o están
     * borrados no aparecen.
     *
     * @param  list<int>  $productoIds
     * @return array<int, ProductoCatalogo> [producto_id => producto]
     */
    public function productos(array $productoIds): array;

    /**
     * De los productos dados, los de la droguería actual que NO son
     * medicamentos. Se pregunta por lo que no es y no por lo que sí, para que
     * el que no aparezca —borrado, de otra droguería, inexistente— se trate
     * como medicamento: en la duda, la regla más estricta.
     *
     * @param  list<int>  $productoIds
     * @return list<int>
     */
    public function noFarmaceuticos(array $productoIds): array;

    /**
     * El registro sanitario del producto ese día, para recibir mercancía
     * (HU-04.3): un medicamento, el de su maestro INVIMA; un producto sin
     * maestro, ninguno conocido y vigente. Null si el producto no es de la
     * droguería actual.
     */
    public function registroSanitario(int $productoId, DateTimeInterface $dia): ?RegistroDelProducto;

    /**
     * Productos de la droguería actual cuyo nombre contiene el texto, para
     * escogerlos al recibir mercancía. Un medicamento se busca por el nombre
     * del maestro o su CUM.
     *
     * @return list<ProductoCatalogo>
     */
    public function buscar(string $texto, int $limite = 15): array;
}
