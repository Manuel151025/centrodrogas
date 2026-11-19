<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Contracts\ProductoCatalogo;
use App\Modules\Catalogo\Contracts\ProductoRetirado;
use App\Modules\Catalogo\Contracts\RegistroDelProducto;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Shared\Enums\CondicionVenta;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

final class ConsultaCatalogoEloquent implements ConsultaCatalogo
{
    public function noFarmaceuticos(array $productoIds): array
    {
        if ($productoIds === []) {
            return [];
        }

        return Producto::query()->whereKey($productoIds)->noFarmaceuticos()->pluck('id')->all();
    }

    public function vigentesPorTipo(array $productoIds): array
    {
        $tipos = ['medicamentos' => [], 'otros' => []];
        if ($productoIds === []) {
            return $tipos;
        }

        // El global scope deja solo la droguería actual; SoftDeletes, los vigentes.
        foreach (Producto::query()->whereKey($productoIds)->get(['id', 'catalogo_maestro_id']) as $producto) {
            $tipos[$producto->esMedicamento() ? 'medicamentos' : 'otros'][] = (int) $producto->id;
        }

        return $tipos;
    }

    public function retirados(): array
    {
        $retirados = [];
        // Su maestro sin el global scope: el de un retirado puede ser una referencia local ya fusionada (HU-03.6).
        foreach (Producto::onlyTrashed()->with(['maestro' => fn ($maestro) => $maestro->withoutGlobalScope('visibles')])->orderBy('id')->get() as $producto) {
            $maestro = $producto->maestro;
            $retirados[$producto->id] = new ProductoRetirado(
                id: $producto->id,
                nombre: $maestro?->nombre_comercial ?? $producto->nombre,
                esMedicamento: $producto->esMedicamento(),
                // Un medicamento sin su maestro: en la duda, control especial.
                esControlEspecial: $producto->esMedicamento() && ($maestro?->condicion_venta->esControlEspecial() ?? true),
                retiradoEl: DateTimeImmutable::createFromInterface($producto->deleted_at),
            );
        }

        return $retirados;
    }

    public function registroSanitario(int $productoId, DateTimeInterface $dia): ?RegistroDelProducto
    {
        $producto = Producto::query()->with('maestro')->find($productoId);

        if ($producto === null) {
            return null;
        }

        if (! $producto->esMedicamento()) {
            return new RegistroDelProducto(numero: null, estado: null, vence: null, vigente: true);
        }

        // Falla cerrado, como producto(): un medicamento sin maestro no está vigente.
        $maestro = $producto->maestro;

        return new RegistroDelProducto(
            numero: $maestro?->registro_sanitario,
            // Lo que dejó de figurar lo dice en vez del último estado leído (HU-03.5).
            estado: $maestro?->ausente_desde !== null ? 'No figura en el listado de vigentes del INVIMA' : $maestro?->estado_registro,
            vence: $maestro?->vence_registro?->format('Y-m-d'),
            vigente: $maestro?->registroVigenteEn($dia) ?? false,
        );
    }

    public function buscar(string $texto, int $limite = 15): array
    {
        $texto = trim($texto);
        if (mb_strlen($texto) < 2) {
            return [];
        }
        $like = '%'.addcslashes($texto, '%_\\').'%';

        return Producto::query()->with('maestro')
            ->where(fn (Builder $q) => $q->where('nombre', 'like', $like)
                ->orWhereHas('maestro', fn (Builder $m) => $m->where('nombre_comercial', 'like', $like)->orWhere('cum', 'like', addcslashes($texto, '%_\\').'%')))
            ->orderBy('nombre')
            ->limit($limite)
            ->get()
            ->map(fn (Producto $producto): ProductoCatalogo => $this->aContrato($producto))
            ->all();
    }

    public function producto(int $productoId): ?ProductoCatalogo
    {
        // El global scope deja solo la droguería actual; SoftDeletes, los vigentes.
        $producto = Producto::query()->with('maestro')->find($productoId);

        return $producto === null ? null : $this->aContrato($producto);
    }

    public function productos(array $productoIds): array
    {
        $productos = [];
        foreach (array_chunk(array_values(array_unique($productoIds)), 500) as $grupo) {
            foreach (Producto::query()->with('maestro')->whereKey($grupo)->get() as $producto) {
                $productos[$producto->id] = $this->aContrato($producto);
            }
        }

        return $productos;
    }

    private function aContrato(Producto $producto): ProductoCatalogo
    {
        if (! $producto->esMedicamento()) {
            return new ProductoCatalogo(
                id: $producto->id,
                nombre: $producto->nombre,
                esMedicamento: false,
                condicionVenta: CondicionVenta::VentaLibre,
                clasificado: true,
                requiereCadenaFrio: false,
                precio: $producto->precio,
                precioMaximoRegulado: null,
                publicado: $producto->publicado,
            );
        }

        // Falla cerrado: un medicamento cuyo maestro no carga nunca se
        // reporta como venta libre ni como si no necesitara frío.
        $maestro = $producto->maestro
            ?? throw new LogicException("El producto #{$producto->id} es un medicamento y su maestro no carga: no se puede saber cómo se vende.");

        return new ProductoCatalogo(
            id: $producto->id,
            // El nombre de un medicamento es el del maestro: si el INVIMA lo cambia, cambia aquí.
            nombre: $maestro->nombre_comercial,
            esMedicamento: true,
            condicionVenta: $maestro->condicion_venta,
            clasificado: ! $maestro->porClasificar(),
            requiereCadenaFrio: $maestro->requiere_cadena_frio,
            precio: $producto->precio,
            precioMaximoRegulado: $maestro->precio_maximo_regulado,
            publicado: $producto->publicado,
        );
    }
}
