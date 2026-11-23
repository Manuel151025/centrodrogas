<?php

use App\Modules\Catalogo\Actions\AnalizarLista;
use App\Modules\Catalogo\Actions\ConfirmarImportacion;
use App\Modules\Catalogo\Actions\DeshacerImportacion;
use App\Modules\Catalogo\Actions\MapearLista;
use App\Modules\Catalogo\Actions\SubirLista;
use App\Modules\Catalogo\Enums\ResultadoDeDeshacer;
use App\Modules\Catalogo\Enums\ResultadoDeFila;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\ImportacionFila;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\User;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/*
 * Dos workers importando la misma lista a la vez (HU-05.3), con procesos PHP
 * reales: pasa si se reanuda una importación mientras el job anterior seguía
 * vivo. Cada fila se importa en su transacción con la fila bloqueada, y el
 * que llega segundo la encuentra hecha: ningún producto se crea ni se cambia
 * dos veces y ninguna fila cambia de resultado.
 *
 * Las filas que cambian el precio son las que delatan la falta del bloqueo:
 * el segundo worker chocaría con la `version` y dejaría la fila como fallida.
 * Las que crean las protege además el índice del slug. Dentro de la
 * transacción de una prueba normal nada de esto se puede ver.
 */

afterEach(fn () => $this->truncateTablesForAllConnections());

beforeEach(function () {
    Storage::fake('local');
    $this->drogueria = Drogueria::factory()->create();
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();
    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);
    $this->panales = Categoria::factory()->create(['nombre' => 'Pañales', 'slug' => 'panales', 'activa' => true]);

    $this->entorno = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'DB_URL' => ''];
    $this->deadlocks = fn (): int => (int) DB::selectOne("select count as n from information_schema.innodb_metrics where name = 'lock_deadlocks'")->n;
});

it('dos workers con la misma lista a la vez: cada producto se crea o cambia una vez y cada fila queda «importada»', function () {
    $cambian = 20;
    $nuevos = 10;
    $lineas = '';
    foreach (range(1, $cambian) as $i) {
        Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => "Toallas {$i}", 'marca' => null, 'presentacion' => null, 'precio' => '8000.00']);
        $lineas .= "Toallas {$i};8900;Pañales\n";
        if ($i <= $nuevos) {
            $lineas .= "Pañales etapa {$i};45900;Pañales\n";
        }
    }
    $ruta = tempnam(sys_get_temp_dir(), 'lista');
    file_put_contents($ruta, "Descripción;Precio de venta;Categoría\n".$lineas);
    $importacion = app(SubirLista::class)->handle($ruta, 'lista.csv', $this->administrador->id);
    app(MapearLista::class)->handle($importacion->id, 'CSV', 1, ['nombre' => 0, 'precio' => 1, 'categoria' => 2], null, $this->administrador->id);
    app(AnalizarLista::class)->handle($importacion->id, $this->administrador->id);
    Queue::fake();
    app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);

    $antes = ($this->deadlocks)();
    $arranque = (string) (microtime(true) + 3);
    $procesos = array_map(fn (): Process => tap(new Process(
        [PHP_BINARY, base_path('tests/Concurrencia/importador.php'), (string) $this->drogueria->id, (string) $importacion->id, $arranque, 'importar'],
        base_path(), $this->entorno, null, 120,
    ))->start(), range(1, 2));
    $salidas = array_map(fn (Process $p): string => trim(tap($p)->wait()->getOutput()), $procesos);

    expect($salidas)->toBe(['ok', 'ok'])
        ->and(Producto::count())->toBe($cambian + $nuevos)
        ->and(Producto::query()->where('precio', '8900.00')->count())->toBe($cambian)
        ->and(RegistroAuditoria::query()->where('accion', 'producto.creado')->count())->toBe($nuevos)
        ->and(RegistroAuditoria::query()->where('accion', 'producto.precio_cambiado')->count())->toBe($cambian)
        ->and(ImportacionFila::query()->where('importacion_id', $importacion->id)->where('resultado', ResultadoDeFila::Hecho->value)->count())->toBe($cambian + $nuevos)
        ->and(RegistroAuditoria::query()->where('accion', 'importacion.terminada')->count())->toBe(1)
        ->and(($this->deadlocks)() - $antes)->toBe(0);
});

it('dos workers deshaciendo la misma importación a la vez: cada fila se deshace una vez (HU-05.4)', function () {
    $cambian = 20;
    $lineas = '';
    foreach (range(1, $cambian) as $i) {
        Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => "Toallas {$i}", 'marca' => null, 'presentacion' => null, 'precio' => '8000.00']);
        $lineas .= "Toallas {$i};8900;Pañales\n";
    }
    $ruta = tempnam(sys_get_temp_dir(), 'lista');
    file_put_contents($ruta, 'Descripción;Precio de venta;Categoría
'.$lineas);
    $importacion = app(SubirLista::class)->handle($ruta, 'lista.csv', $this->administrador->id);
    app(MapearLista::class)->handle($importacion->id, 'CSV', 1, ['nombre' => 0, 'precio' => 1, 'categoria' => 2], null, $this->administrador->id);
    app(AnalizarLista::class)->handle($importacion->id, $this->administrador->id);
    app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id);
    Queue::fake();
    app(DeshacerImportacion::class)->handle($importacion->id, $this->administrador->id);

    $antes = ($this->deadlocks)();
    $arranque = (string) (microtime(true) + 3);
    $procesos = array_map(fn (): Process => tap(new Process(
        [PHP_BINARY, base_path('tests/Concurrencia/importador.php'), (string) $this->drogueria->id, (string) $importacion->id, $arranque, 'deshacer'],
        base_path(), $this->entorno, null, 120,
    ))->start(), range(1, 2));
    $salidas = array_map(fn (Process $p): string => trim(tap($p)->wait()->getOutput()), $procesos);

    expect($salidas)->toBe(['ok', 'ok'])
        ->and(Producto::query()->where('precio', '8000.00')->count())->toBe($cambian)
        ->and(RegistroAuditoria::query()->where('accion', 'producto.precio_cambiado')->count())->toBe(2 * $cambian)
        ->and(ImportacionFila::query()->where('importacion_id', $importacion->id)->where('deshecho', ResultadoDeDeshacer::Deshecha->value)->count())->toBe($cambian)
        ->and(RegistroAuditoria::query()->where('accion', 'importacion.deshecha')->count())->toBe(1)
        ->and(($this->deadlocks)() - $antes)->toBe(0);
});
