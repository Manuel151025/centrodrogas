<?php

namespace App\Modules\Identidad\Exceptions;

use App\Modules\Identidad\Models\Consentimiento;
use RuntimeException;

/** El texto de una versión ya aceptada cambió: lo que hay hoy no es lo que se aceptó. */
final class DocumentoLegalAlterado extends RuntimeException
{
    public static function en(Consentimiento $consentimiento): self
    {
        return new self(
            "El texto de la versión {$consentimiento->version_documento} de «{$consentimiento->tipo->etiqueta()}» "
            ."cambió después de que el usuario #{$consentimiento->user_id} lo aceptara: su hash ya no coincide con el registrado."
        );
    }
}
