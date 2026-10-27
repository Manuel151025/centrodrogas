<?php

namespace App\Modules\Identidad\Console;

use App\Modules\Identidad\Actions\CrearAdministrador;
use App\Modules\Identidad\Exceptions\AdministradorRechazado;
use App\Support\Tenancy\Drogueria;
use Illuminate\Console\Command;

/**
 * Crea la cuenta del administrador de la droguería. Lo corre una persona en
 * una terminal interactiva: la contraseña se escribe sin eco y no pasa por
 * argumentos, variables de entorno, el repositorio ni la salida. Sin terminal
 * interactiva se niega, en vez de pedirla con eco.
 *
 * Si la droguería ya tiene administrador, se niega salvo con --adicional: el
 * resto del personal lo crea un administrador desde el panel (RF01-08).
 */
final class ComandoCrearAdministrador extends Command
{
    protected $signature = 'identidad:crear-administrador
        {--email= : Correo del administrador}
        {--nombre= : Nombre}
        {--apellidos= : Apellidos}
        {--nit= : NIT de la droguería, si hay más de una}
        {--adicional : Crear otro administrador aunque la droguería ya tenga uno}';

    protected $description = 'Crea la cuenta del administrador de la droguería (sin contraseña en el repositorio, el entorno ni la salida)';

    public function handle(CrearAdministrador $crear): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Este comando necesita una terminal interactiva para pedir la contraseña sin eco.');

            return self::FAILURE;
        }

        $drogueria = $this->drogueria();
        if ($drogueria === null) {
            return self::FAILURE;
        }

        $email = $this->option('email') ?: $this->ask('Correo del administrador');
        $nombre = $this->option('nombre') ?: $this->ask('Nombre');
        $apellidos = $this->option('apellidos') ?: $this->ask('Apellidos');
        $contrasena = (string) $this->secret('Contraseña (mínimo '.AdministradorRechazado::LONGITUD_MINIMA.' caracteres, no se muestra)', false);

        if ($contrasena !== (string) $this->secret('Repite la contraseña', false)) {
            $this->error('Las contraseñas no coinciden. No se creó nada.');

            return self::FAILURE;
        }

        try {
            $administrador = $crear->handle($drogueria->id, (string) $nombre, (string) $apellidos, (string) $email, $contrasena, (bool) $this->option('adicional'));
        } catch (AdministradorRechazado $rechazo) {
            $this->error($rechazo->getMessage());

            return self::FAILURE;
        }

        $this->info("Administrador #{$administrador->id} creado en {$drogueria->nombre}.");
        $this->line('Pendiente: asignarle el rol director_tecnico cuando se registre su registro sanitario (todavía no hay pantalla para eso).');

        return self::SUCCESS;
    }

    private function drogueria(): ?Drogueria
    {
        $nit = $this->option('nit');
        $candidatas = Drogueria::query()
            ->where('activa', true)
            ->when($nit, fn ($consulta) => $consulta->where('nit', $nit))
            ->get();

        if ($candidatas->count() !== 1) {
            $this->error($candidatas->isEmpty()
                ? 'No hay ninguna droguería activa'.($nit ? " con NIT {$nit}" : '').': corre primero php artisan db:seed.'
                : 'Hay varias droguerías: indica cuál con --nit.');

            return null;
        }

        return $candidatas->first();
    }
}
