<?php

use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Tenancy\Drogueria;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
 * El orden de los bloqueos entre el maestro y el producto (doc 07, #22), con
 * procesos PHP reales. Cambiar el precio y publicar bloqueaban el producto y
 * después el maestro; clasificar bloquea el maestro y después el producto
 * (para sacarlo de la tienda). Cruzados, chocaban en un deadlock (error 1213,
 * comprobado con el orden viejo). Ahora todos bloquean primero el maestro.
 *
 * Cada ronda: un retenedor toma el maestro; mientras tanto se pone en fila
 * primero la reclasificación y, 0,3 s después, la acción sobre el producto
 * (que con el orden viejo ya tenía el producto). Al soltarlo, la
 * reclasificación entra primero y necesita el producto: con el orden viejo,
 * deadlock. Cuatro rondas, por si el orden de la fila varía.
 */

afterEach(fn () => $this->truncateTablesForAllConnections());

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create();
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();
    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);
    $this->regente = User::factory()->deDrogueria($this->drogueria)->create();
    PersonalSanitario::factory()->for($this->regente, 'usuario')->create(['vigencia_hasta' => '2030-12-31']);
    $this->regente->assignRole(RolBase::DirectorTecnico->value);
    $this->entorno = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'DB_URL' => ''];
    $this->deadlocks = fn (): int => (int) DB::selectOne("select count as n from information_schema.innodb_metrics where name = 'lock_deadlocks'")->n;
});

it('cambiar el precio o publicar mientras el regente reclasifica el medicamento no choca en un deadlock', function (string $script, array $resultados) {
    $antes = ($this->deadlocks)();
    $salidas = [];

    foreach (range(1, 4) as $ronda) {
        $maestro = CatalogoMaestro::factory()->condicion(CondicionVenta::VentaLibre)->create(['requiere_cadena_frio' => false]);
        $producto = Producto::factory()->deMaestro($maestro)->publicado()->create(['precio' => '10000.00']);

        $inicio = microtime(true) + 3;
        $arranque = sprintf('%.6f', $inicio + 0.4);
        $despues = sprintf('%.6f', $inicio + 0.7);
        $proceso = fn (string $nombre, array $argumentos) => new Process([PHP_BINARY, base_path("tests/Concurrencia/{$nombre}"), ...array_map('strval', $argumentos)], base_path(), $this->entorno, null, 90);
        $sobreElProducto = $script === 'cambiador.php'
            ? [$this->drogueria->id, $this->administrador->id, $producto->id, $producto->fresh()->version, '11000', $despues]
            : [$this->drogueria->id, $this->administrador->id, $producto->id, $producto->fresh()->version, $despues];

        $procesos = [
            $proceso('retenedor.php', [$maestro->id, sprintf('%.6f', $inicio), '1.5', 'catalogo_maestro']),
            $proceso($script, $sobreElProducto),
            $proceso('clasificador.php', [$this->drogueria->id, $this->regente->id, $maestro->id, $maestro->fresh()->version, $arranque]),
        ];
        foreach ($procesos as $p) {
            $p->start();
        }
        $salidas[$ronda] = array_map(fn (Process $p): string => trim(tap($p)->wait()->getOutput()), $procesos);

        // Al final de cada ronda, el medicamento es de control especial y ya no está en la tienda.
        expect($maestro->fresh()->condicion_venta)->toBe(CondicionVenta::ControlEspecial)
            ->and($producto->fresh()->publicado)->toBeFalse();
    }

    foreach ($salidas as [$retenedor, $sobreElProducto, $clasificacion]) {
        expect($retenedor)->toBe('retenido')
            ->and($sobreElProducto)->toBeIn($resultados)
            ->and($clasificacion)->toBe('clasificado');
    }
    expect(($this->deadlocks)() - $antes)->toBe(0);
})->with([
    'cambiar el precio' => ['cambiador.php', ['cambiado', 'desactualizado']],
    'publicar' => ['publicador.php', ['publicado', 'negado', 'desactualizado']],
]);
