<?php

namespace App\Modules\Identidad\Data;

use App\Modules\Identidad\Enums\TipoConsentimiento;

/** Una versión publicada de un texto legal, tal como la lee quien la acepta. */
final readonly class DocumentoLegal
{
    public function __construct(
        public TipoConsentimiento $tipo,
        public string $version,
        public string $texto,
    ) {}

    /** SHA-256 del texto: la huella que queda en `consentimientos.hash_texto`. */
    public function hash(): string
    {
        return hash('sha256', $this->texto);
    }
}
