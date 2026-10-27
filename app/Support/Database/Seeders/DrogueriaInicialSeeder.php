<?php

namespace App\Support\Database\Seeders;

use App\Support\Tenancy\Drogueria;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * El establecimiento con el que arranca el sistema, con los datos del entorno
 * (config/drogueria.php). Solo actúa la primera vez: si ya existe alguna
 * droguería, no hace nada, aunque el NIT del entorno ya no coincida (se pudo
 * corregir después desde la administración, M18). Así un despliegue nunca
 * crea una segunda droguería ni pisa datos cambiados.
 */
final class DrogueriaInicialSeeder extends Seeder
{
    private const OBLIGATORIOS = ['nombre', 'razon_social', 'nit'];

    public function run(): void
    {
        if (Drogueria::query()->exists()) {
            return;
        }

        $datos = array_filter(config('drogueria.inicial', []), fn ($valor): bool => $valor !== null && $valor !== '');

        $faltan = array_diff(self::OBLIGATORIOS, array_keys($datos));
        if ($faltan !== []) {
            throw new RuntimeException(
                'Para crear la droguería inicial faltan en el entorno: '.implode(', ', array_map(fn (string $c): string => 'DROGUERIA_'.strtoupper($c), $faltan)).'. '
                .'Son datos reales del establecimiento: no se inventan. Ver config/drogueria.php.'
            );
        }

        Drogueria::create($datos);
    }
}
