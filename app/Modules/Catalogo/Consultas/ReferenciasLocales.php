<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Support\Collection;

/**
 * Las referencias locales de la droguería actual (HU-03.6), también las ya
 * fusionadas (son historia), con la del INVIMA propuesta o con la que se
 * fusionaron. Primero las que esperan que el regente decida.
 */
final class ReferenciasLocales
{
    public function __construct(private readonly DrogueriaActual $drogueria) {}

    /** @return Collection<int, CatalogoMaestro> */
    public function deLaDrogueria(): Collection
    {
        $locales = CatalogoMaestro::withoutGlobalScope('visibles')
            ->where('origen', CatalogoMaestro::ORIGEN_LOCAL)
            ->where('drogueria_id', $this->drogueria->id())
            ->orderByRaw('fusion_propuesta_con IS NULL')
            ->orderByRaw('fusionada_con IS NOT NULL')
            ->orderBy('nombre_comercial')
            ->get();

        $delInvima = CatalogoMaestro::withoutGlobalScope('visibles')
            ->whereKey($locales->pluck('fusion_propuesta_con')->merge($locales->pluck('fusionada_con'))->filter()->unique()->values()->all())
            ->get(['id', 'cum', 'nombre_comercial', 'registro_sanitario', 'principio_activo', 'concentracion', 'forma_farmaceutica',
                'presentacion_comercial', 'condicion_venta', 'requiere_cadena_frio', 'precio_maximo_regulado', 'clasificado_at'])
            ->keyBy('id');

        return $locales->each(function (CatalogoMaestro $local) use ($delInvima): void {
            $local->setRelation('delInvima', $delInvima->get($local->fusion_propuesta_con ?? $local->fusionada_con));
        });
    }

    public function cuantasPorFusionar(): int
    {
        return CatalogoMaestro::query()
            ->where('origen', CatalogoMaestro::ORIGEN_LOCAL)
            ->where('drogueria_id', $this->drogueria->id())
            ->whereNotNull('fusion_propuesta_con')
            ->count();
    }
}
