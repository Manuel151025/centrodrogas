<?php

namespace App\Modules\Identidad\Contracts;

use DateTimeImmutable;

/**
 * Lo que Identidad responde sobre el personal sanitario, para que los demás
 * módulos verifiquen R09 sin importar sus modelos.
 */
interface ConsultaPersonalSanitario
{
    /**
     * El registro con el que el usuario puede ejercer en la fecha dada, o null
     * si ese día no tiene ninguno vigente. Si tiene varios, el que vence más
     * tarde. La fecha la pone quien pregunta: la consulta no lee el reloj.
     */
    public function registroVigente(int $userId, DateTimeImmutable $fecha): ?RegistroSanitario;
}
