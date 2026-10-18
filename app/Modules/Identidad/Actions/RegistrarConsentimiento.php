<?php

namespace App\Modules\Identidad\Actions;

use App\Modules\Identidad\Consultas\DocumentosLegales;
use App\Modules\Identidad\Enums\TipoConsentimiento;
use App\Modules\Identidad\Models\Consentimiento;
use App\Modules\Identidad\Models\User;

/**
 * El usuario acepta la versión vigente de un documento legal, y queda la
 * prueba de cuál fue (RF01-06, RF01-07). Que la aceptación sea explícita —sin
 * casillas premarcadas— lo garantiza la interfaz que llama a esta acción.
 */
final class RegistrarConsentimiento
{
    public function __construct(private readonly DocumentosLegales $documentos) {}

    public function handle(User $usuario, TipoConsentimiento $tipo, ?string $ip = null, ?string $userAgent = null): Consentimiento
    {
        $documento = $this->documentos->vigente($tipo);

        return $usuario->consentimientos()->create([
            'tipo' => $tipo,
            'version_documento' => $documento->version,
            'hash_texto' => $documento->hash(),
            'aceptado_at' => now(),
            'ip' => $ip,
            'user_agent' => $userAgent,
        ]);
    }
}
