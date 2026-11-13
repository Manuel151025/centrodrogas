<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Exceptions\ClasificacionRechazada;
use App\Modules\Catalogo\Models\PrincipioControlEspecial;
use App\Support\Auditoria\Bitacora;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * El regente agrega un principio activo a la lista de control especial
 * (HU-03.2). Queda en la bitácora con quién lo agregó. Agregar uno que ya
 * está no hace nada, tampoco si dos lo agregan a la vez.
 */
final class AgregarPrincipioControlEspecial
{
    public function __construct(private readonly Bitacora $bitacora) {}

    public function handle(string $nombre, int $userId): PrincipioControlEspecial
    {
        $normalizado = PrincipioControlEspecial::normalizar($nombre);

        if (mb_strlen($normalizado) < 3 || mb_strlen($normalizado) > 255) {
            throw ClasificacionRechazada::principioInvalido();
        }

        try {
            return DB::transaction(function () use ($normalizado, $userId): PrincipioControlEspecial {
                $existente = PrincipioControlEspecial::query()->where('nombre', $normalizado)->first();
                if ($existente !== null) {
                    return $existente;
                }

                $principio = new PrincipioControlEspecial;
                $principio->forceFill(['nombre' => $normalizado, 'agregado_por' => $userId])->save();

                $this->bitacora->registrar('control_especial.principio_agregado', $userId, 'principio_control_especial', $principio->id, despues: ['nombre' => $normalizado]);

                return $principio;
            });
        } catch (UniqueConstraintViolationException) {
            // Otro lo agregó entre la búsqueda y el INSERT: ya está.
            return PrincipioControlEspecial::query()->where('nombre', $normalizado)->firstOrFail();
        }
    }
}
