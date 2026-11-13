<?php

namespace App\Modules\Catalogo\Consultas;

use App\Modules\Catalogo\Models\PrincipioControlEspecial;

/**
 * La lista de control especial como la ve el regente: cada principio con
 * cuántos medicamentos ya clasificados fuera de control especial lo contienen.
 * Lo clasificado antes de que el principio entrara a la lista nunca se
 * advirtió: así el regente sabe qué revisar.
 */
final class ListaDeControlEspecial
{
    public function __construct(private readonly AdvertenciaControlEspecial $advertencia) {}

    /** @return list<array{id: int, nombre: string, por_revisar: int}> */
    public function todos(): array
    {
        return PrincipioControlEspecial::query()->orderBy('nombre')->get(['id', 'nombre'])
            ->map(fn (PrincipioControlEspecial $principio): array => [
                'id' => $principio->id,
                'nombre' => $principio->nombre,
                'por_revisar' => $this->advertencia->clasificadosFueraDeControlQueLoContienen($principio->nombre),
            ])
            ->all();
    }
}
