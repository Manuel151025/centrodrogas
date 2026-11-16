<?php

namespace Database\Seeders;

use App\Modules\Catalogo\Database\Seeders\CategoriasInicialesSeeder;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Support\Database\Seeders\DrogueriaInicialSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Lo que necesita el sistema para arrancar. Se corre en cada despliegue
     * (`db:seed --force` en producción): los tres seeders son idempotentes.
     *
     * La cuenta del administrador NO se crea aquí: un seeder corre en el
     * despliegue y su salida queda en los logs. La crea una persona, una vez,
     * con `php artisan identidad:crear-administrador`.
     */
    public function run(): void
    {
        $this->call([
            DrogueriaInicialSeeder::class,
            RolesYPermisosSeeder::class,
            CategoriasInicialesSeeder::class,
        ]);
    }
}
