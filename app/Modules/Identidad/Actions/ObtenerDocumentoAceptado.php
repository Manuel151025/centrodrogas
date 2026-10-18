<?php

namespace App\Modules\Identidad\Actions;

use App\Modules\Identidad\Consultas\DocumentosLegales;
use App\Modules\Identidad\Data\DocumentoLegal;
use App\Modules\Identidad\Exceptions\DocumentoLegalAlterado;
use App\Modules\Identidad\Models\Consentimiento;

/**
 * El texto exacto que el usuario aceptó, verificado contra el hash que se
 * guardó al aceptar. Si el archivo de esa versión se editó después, no
 * devuelve un texto que nadie aceptó: lanza DocumentoLegalAlterado.
 */
final class ObtenerDocumentoAceptado
{
    public function __construct(private readonly DocumentosLegales $documentos) {}

    public function handle(Consentimiento $consentimiento): DocumentoLegal
    {
        $documento = $this->documentos->version($consentimiento->tipo, $consentimiento->version_documento);

        if (! hash_equals($consentimiento->hash_texto, $documento->hash())) {
            throw DocumentoLegalAlterado::en($consentimiento);
        }

        return $documento;
    }
}
