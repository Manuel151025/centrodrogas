<?php

namespace App\Modules\Identidad\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * El correo con el enlace para cambiar la contraseña (RF01-04), por la cola
 * (regla 4 del CLAUDE.md). Los textos salen de lang/es.json.
 */
final class EnlaceParaCambiarClave extends ResetPassword implements ShouldQueue
{
    use Queueable;
}
