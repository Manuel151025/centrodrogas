<?php

namespace App\Modules\Identidad\Exceptions;

use App\Modules\Identidad\Enums\TipoDocumento;
use App\Modules\Identidad\Models\User;
use DomainException;

/** El titular de una cuenta se iba a identificar con un documento que no es de adulto. */
final class DocumentoNoAdmitidoParaTitular extends DomainException
{
    public static function para(TipoDocumento $tipo): self
    {
        $admitidos = array_map(fn (TipoDocumento $admitido): string => $admitido->etiqueta(), User::DOCUMENTOS_DE_TITULAR);

        return new self(
            "«{$tipo->etiqueta()}» no sirve para ser titular de una cuenta. "
            .'El titular se identifica con '.implode(', ', $admitidos).'.'
        );
    }
}
