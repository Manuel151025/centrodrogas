<?php

namespace App\Modules\Catalogo\Exceptions;

use RuntimeException;

final class ImportacionEnCurso extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Ya hay una importación del maestro en curso. Espera a que termine e inténtalo de nuevo.');
    }
}
