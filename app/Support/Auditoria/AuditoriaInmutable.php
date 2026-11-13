<?php

namespace App\Support\Auditoria;

use LogicException;

final class AuditoriaInmutable extends LogicException
{
    public static function alModificar(): self
    {
        return new self('Un registro de auditoría no se modifica.');
    }

    public static function alBorrar(): self
    {
        return new self('Un registro de auditoría no se borra.');
    }
}
