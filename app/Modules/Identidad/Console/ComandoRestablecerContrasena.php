<?php

namespace App\Modules\Identidad\Console;

use App\Modules\Identidad\Actions\RestablecerContrasena;
use App\Modules\Identidad\Exceptions\AdministradorRechazado;
use App\Modules\Identidad\Exceptions\RestablecimientoRechazado;
use App\Support\Tenancy\Drogueria;
use Illuminate\Console\Command;

/**
 * Le pone una contraseña nueva a una cuenta del personal (doc 11): mientras
 * no haya correo, es como se vuelve a entrar si alguien la olvida. Lo corre
 * una persona en una terminal interactiva: la contraseña se escribe sin eco y
 * dos veces, y no pasa por argumentos, el entorno ni la salida.
 */
final class ComandoRestablecerContrasena extends Command
{
    protected $signature = 'identidad:restablecer-contrasena
        {--email= : Correo de la cuenta}
        {--nit= : NIT de la droguería, si hay más de una}';

    protected $description = 'Pone una contraseña nueva a una cuenta del personal y cierra sus sesiones (sin contraseña en la salida)';

    public function handle(RestablecerContrasena $restablecer): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Este comando necesita una terminal interactiva para pedir la contraseña sin eco.');

            return self::FAILURE;
        }

        $nit = $this->option('nit');
        $candidatas = Drogueria::query()->where('activa', true)->when($nit, fn ($q) => $q->where('nit', $nit))->get();
        if ($candidatas->count() !== 1) {
            $this->error($candidatas->isEmpty() ? 'No hay ninguna droguería activa'.($nit ? " con NIT {$nit}" : '').'.' : 'Hay varias droguerías: indica cuál con --nit.');

            return self::FAILURE;
        }
        $drogueria = $candidatas->first();

        $email = (string) ($this->option('email') ?: $this->ask('Correo de la cuenta'));
        $contrasena = (string) $this->secret('Contraseña nueva (mínimo '.AdministradorRechazado::LONGITUD_MINIMA.' caracteres, no se muestra)', false);
        if ($contrasena !== (string) $this->secret('Repite la contraseña', false)) {
            $this->error('Las contraseñas no coinciden. No se cambió nada.');

            return self::FAILURE;
        }

        try {
            $restablecer->handle($drogueria->id, $email, $contrasena);
        } catch (RestablecimientoRechazado $rechazo) {
            $this->error($rechazo->getMessage());

            return self::FAILURE;
        }

        $this->info('Contraseña cambiada. Sus sesiones abiertas se cerraron; la verificación en dos pasos sigue igual.');

        return self::SUCCESS;
    }
}
