<?php

namespace App\Modules\Identidad\Consultas;

use App\Modules\Identidad\Contracts\ConsultaPersonalSanitario;
use App\Modules\Identidad\Contracts\RegistroSanitario;
use App\Modules\Identidad\Models\PersonalSanitario;
use DateTimeImmutable;

final class ConsultaPersonalSanitarioEloquent implements ConsultaPersonalSanitario
{
    public function registroVigente(int $userId, DateTimeImmutable $fecha): ?RegistroSanitario
    {
        $registro = PersonalSanitario::query()
            ->where('user_id', $userId)
            ->vigentesEn($fecha)
            ->orderByDesc('vigencia_hasta')
            ->first();

        if ($registro === null) {
            return null;
        }

        return new RegistroSanitario(
            userId: (int) $registro->user_id,
            numeroRegistro: $registro->numero_registro,
            entidadExpide: $registro->entidad_expide,
            // DateTimeImmutable simple, no Carbon: puede terminar en un DTO del motor.
            vigenciaHasta: DateTimeImmutable::createFromInterface($registro->vigencia_hasta),
        );
    }
}
