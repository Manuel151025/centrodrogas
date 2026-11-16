<?php

namespace App\Modules\Catalogo\Database\Seeders;

use App\Modules\Catalogo\Actions\ActivarProductoDesdeMaestro;
use App\Modules\Catalogo\Models\Categoria;
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Las categorías con las que arranca la tienda de cada droguería activa
 * (HU-04.2, decisión del propietario): el surtido que sí se exhibe. Corre en
 * cada despliegue, pero solo siembra una droguería que todavía no tiene
 * ninguna categoría propia: si el propietario renombra o borra una, el
 * siguiente despliegue no se la devuelve. «Medicamentos» no cuenta: la crea
 * la activación, oculta.
 *
 * Límites conocidos: si el propietario borrara TODAS sus categorías, el
 * siguiente despliegue sembraría de nuevo (borrar categorías es de M06, que lo
 * tendrá que considerar); dos despliegues a la vez chocarían contra el índice
 * único y uno fallaría sin dejar nada a medias. Deja establecida la última
 * droguería recorrida: un seeder vive su propio proceso.
 */
final class CategoriasInicialesSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string}> nombre y slug, en el orden del menú */
    public const INICIALES = [
        ['Pañales', 'panales'],
        ['Cuidado del bebé', 'cuidado-del-bebe'],
        ['Aseo personal', 'aseo-personal'],
        ['Cosméticos', 'cosmeticos'],
        ['Bebidas', 'bebidas'],
        ['Dispositivos médicos', 'dispositivos-medicos'],
    ];

    public function run(): void
    {
        foreach (Drogueria::query()->where('activa', true)->pluck('id') as $drogueriaId) {
            app(DrogueriaActual::class)->establecer($drogueriaId);
            $this->sembrar();
        }
    }

    private function sembrar(): void
    {
        DB::transaction(function (): void {
            if (Categoria::query()->where('slug', '!=', ActivarProductoDesdeMaestro::SLUG_CATEGORIA)->exists()) {
                return;
            }

            foreach (self::INICIALES as $orden => [$nombre, $slug]) {
                Categoria::query()->create(['nombre' => $nombre, 'slug' => $slug, 'orden' => $orden + 1, 'navegable' => true, 'activa' => true]);
            }
        });
    }
}
