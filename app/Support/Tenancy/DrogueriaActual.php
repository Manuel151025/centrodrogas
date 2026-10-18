<?php

namespace App\Support\Tenancy;

/**
 * La droguería en cuyo nombre corre la petición, el job o el comando.
 *
 * Falla cerrado: si nadie la estableció, consultar datos de una droguería
 * lanza excepción en vez de devolver los de todas. La establece quien conoce
 * el contexto —el middleware de cada petición, el job con el `drogueria_id`
 * que carga, el seeder— y vive una petición o un job, nunca más.
 */
final class DrogueriaActual
{
    private ?int $id = null;

    public function establecer(int $id): void
    {
        $this->id = $id;
    }

    /** @throws SinDrogueriaActual */
    public function id(): int
    {
        return $this->id ?? throw new SinDrogueriaActual;
    }
}
