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

    /**
     * La droguería, o null si nadie la estableció. Solo para lo compartido que
     * se ve igual sin droguería, como el maestro del INVIMA: sin droguería se
     * ven solo sus filas, no las referencias locales de ninguna (HU-03.6).
     * Para los datos de una droguería, `id()`, que falla cerrado.
     */
    public function idSiHay(): ?int
    {
        return $this->id;
    }
}
