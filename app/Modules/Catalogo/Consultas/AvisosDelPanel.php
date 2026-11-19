<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\AvisoInvima;
use App\Support\Auditoria\HistorialDeAuditoria;
use DateTimeImmutable;
use Illuminate\Support\Collection;

/** Los avisos del INVIMA de la droguería actual que el regente no ha visto (HU-03.5). */
final class AvisosDelPanel
{
    public function __construct(private readonly HistorialDeAuditoria $historial) {}

    /** @return Collection<int, AvisoInvima> los más recientes primero */
    public function pendientes(int $limite = 200): Collection
    {
        return AvisoInvima::query()
            ->with(['producto:id,nombre,catalogo_maestro_id,deleted_at', 'maestro:id,cum,nombre_comercial'])
            ->whereNull('visto_at')
            ->whereNull('resuelto_at')
            ->latest('id')
            ->limit($limite)
            ->get();
    }

    /**
     * Cómo le fue a la última importación del maestro (HU-03.5): cuándo terminó
     * y si el archivo pareció cortado. Null si nunca se ha importado. Así el
     * regente se entera de una importación que corre sola y no salió bien.
     *
     * @return array{cuando: DateTimeImmutable, cortado: bool}|null
     */
    public function ultimaImportacion(): ?array
    {
        $ultima = $this->historial->ultima('catalogo_maestro.importado');

        return $ultima === null ? null : [
            'cuando' => $ultima['cuando'],
            'cortado' => (bool) ($ultima['despues']['ausentes_sin_marcar_por_archivo_cortado'] ?? false),
        ];
    }

    public function cuantosPendientes(): int
    {
        return AvisoInvima::query()->whereNull('visto_at')->whereNull('resuelto_at')->count();
    }
}
