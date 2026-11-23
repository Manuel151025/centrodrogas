<?php

namespace App\Modules\Catalogo\Models;

use App\Modules\Catalogo\Data\Gtin;
use App\Support\Tenancy\PerteneceADrogueria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un código de barras aprendido en la droguería (HU-03.4): apunta al maestro
 * (medicamento) o al producto (lo demás). Lo crea y lo quita una acción.
 * `codigo` se guarda en su forma canónica de 14 cifras (Gtin).
 */
class CodigoBarras extends Model
{
    use PerteneceADrogueria;

    protected $table = 'codigos_barras';

    protected function casts(): array
    {
        return [
            'catalogo_maestro_id' => 'integer',
            'producto_id' => 'integer',
            'asociado_por' => 'integer',
        ];
    }

    /**
     * A qué apunta el código de un producto: un medicamento, a su maestro
     * (el código es de la presentación, no de la ficha de la droguería); lo
     * demás, al producto. Una sola definición para asociarlo (HU-03.4) y para
     * quitarlo al deshacer una importación (HU-05.4).
     *
     * @return array{catalogo_maestro_id: ?int, producto_id: ?int}
     */
    public static function destinoDe(Producto $producto): array
    {
        return $producto->esMedicamento()
            ? ['catalogo_maestro_id' => $producto->catalogo_maestro_id, 'producto_id' => null]
            : ['catalogo_maestro_id' => null, 'producto_id' => $producto->id];
    }

    /** Si este código apunta a ese producto (a su maestro, en un medicamento). */
    public function apuntaA(Producto $producto): bool
    {
        $destino = self::destinoDe($producto);

        return $this->catalogo_maestro_id === $destino['catalogo_maestro_id'] && $this->producto_id === $destino['producto_id'];
    }

    public function maestro(): BelongsTo
    {
        return $this->belongsTo(CatalogoMaestro::class, 'catalogo_maestro_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class)->withTrashed();
    }

    /** De quién es el código, en palabras: una sola definición para los mensajes y la lista. */
    public function nombreDelDestino(): string
    {
        return (string) ($this->catalogo_maestro_id !== null ? $this->maestro?->nombre_comercial : $this->producto?->nombre);
    }

    /** Como viene impreso en la caja. */
    public function paraLeer(): string
    {
        return Gtin::legible($this->codigo);
    }
}
