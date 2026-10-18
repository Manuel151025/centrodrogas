<?php

namespace App\Modules\Identidad\Exceptions;

use App\Modules\Identidad\Enums\TipoConsentimiento;
use RuntimeException;

final class DocumentoLegalNoEncontrado extends RuntimeException
{
    public static function sinVersiones(TipoConsentimiento $tipo): self
    {
        return new self("No hay ninguna versión publicada de «{$tipo->etiqueta()}»: no se puede registrar el consentimiento.");
    }

    public static function version(TipoConsentimiento $tipo, string $version): self
    {
        return new self("No existe la versión {$version} de «{$tipo->etiqueta()}».");
    }
}
