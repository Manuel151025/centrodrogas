<?php

use App\Modules\Catalogo\Actions\AnalizarLista;
use App\Modules\Catalogo\Actions\ConfirmarImportacion;
use App\Modules\Catalogo\Actions\DeshacerImportacion;
use App\Modules\Catalogo\Actions\ElegirProveedorDeLista;
use App\Modules\Catalogo\Actions\MapearLista;
use App\Modules\Catalogo\Actions\SubirLista;
use App\Modules\Catalogo\Consultas\ListasSubidas;
use App\Modules\Catalogo\Exceptions\ListaRechazada;
use App\Modules\Catalogo\Importacion\PlantillaAplicada;
use App\Modules\Catalogo\Livewire\ImportarLista;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Importacion;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Tests\ListasDePrueba;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Contracts\ConsultaProveedores;
use App\Modules\Inventario\Models\Proveedor;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * Recordar el mapeo de cada proveedor (HU-05.5, RF05-04). La plantilla de
 * un proveedor es su última lista importada (no deshecha) en la que algo se
 * importó; la siguiente lista llega con las columnas puestas por el nombre
 * de su encabezado. Lo que falta, lo repetido, lo nuevo y lo que ya no está
 * se señalan; nada se adivina.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);
    $this->administrador->forceFill([
        'two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt('[]'),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->panales = Categoria::factory()->create(['nombre' => 'Pañales', 'slug' => 'panales', 'activa' => true]);
    $this->proveedor = Proveedor::factory()->deDrogueria($this->drogueria)->create(['nombre' => 'Distribuidora del Sur']);

    $this->csv = function (string $contenido): string {
        $ruta = tempnam(sys_get_temp_dir(), 'lista');
        file_put_contents($ruta, $contenido);

        return $ruta;
    };
    $this->importar = function (string $ruta, string $nombre, ?int $proveedorId, string $hoja, array $mapeo, ?int $categoria = null): Importacion {
        $importacion = app(SubirLista::class)->handle($ruta, $nombre, $this->administrador->id, $proveedorId);
        app(MapearLista::class)->handle($importacion->id, $hoja, 1, $mapeo, $categoria, $this->administrador->id);
        app(AnalizarLista::class)->handle($importacion->id, $this->administrador->id);

        return app(ConfirmarImportacion::class)->handle($importacion->id, $this->administrador->id)->fresh();
    };
    $this->primera = fn () => ($this->importar)(
        ($this->csv)("Código;Descripción;Precio público;Línea\n;Pañales etapa 3;45900;Pañales\n"),
        'lista-octubre.csv', $this->proveedor->id, 'CSV', ['codigo_barras' => 0, 'nombre' => 1, 'precio' => 2, 'categoria' => 3], $this->panales->id,
    );
    $this->subir = fn (string $contenido): Importacion => app(SubirLista::class)->handle(($this->csv)($contenido), 'lista.csv', $this->administrador->id, $this->proveedor->id);
    $this->aplicar = fn (Importacion $nueva, ?string $hoja = null, ?int $fila = null): ?PlantillaAplicada => app(ListasSubidas::class)->segunPlantilla($nueva, $this->proveedor->id, $hoja, $fila);
});

it('la siguiente lista del proveedor se mapea por el encabezado, aunque las columnas cambien de orden y de mayúsculas', function () {
    $primera = ($this->primera)();
    $nueva = ($this->subir)("LÍNEA;Precio Público;Descripción;Código\nPañales;46900;Pañales etapa 4;\n");

    $aplicada = ($this->aplicar)($nueva);

    // (El mapeo guardado es JSON: MySQL reordena sus claves; se compara sin orden.)
    expect(app(ListasSubidas::class)->plantillaDe($this->proveedor->id)->id)->toBe($primera->id)
        ->and($aplicada)->proveedor->toBe('Distribuidora del Sur')->hoja->toBe('CSV')->filaEncabezados->toBe(1)
        ->mapeo->toEqual(['codigo_barras' => 3, 'nombre' => 2, 'precio' => 1, 'categoria' => 0])
        ->categoriaId->toBe($this->panales->id)
        ->faltan->toBe([])->nuevas->toBe([])->desaparecidas->toBe([])
        ->and($aplicada->completa())->toBeTrue();
});

it('sin proveedor, o sin terminar de importarse, no hay plantilla', function () {
    $sinProveedor = ($this->importar)(($this->csv)("Descripción;Precio\nPañales etapa 3;45900\n"), 'lista.csv', null, 'CSV', ['nombre' => 0, 'precio' => 1], $this->panales->id);
    expect($sinProveedor->estado->value)->toBe('importada');
    $analizada = ($this->subir)("Descripción;Precio\nToallas;8000\n");
    app(MapearLista::class)->handle($analizada->id, 'CSV', 1, ['nombre' => 0, 'precio' => 1], $this->panales->id, $this->administrador->id);
    app(AnalizarLista::class)->handle($analizada->id, $this->administrador->id);

    expect(app(ListasSubidas::class)->plantillaDe($this->proveedor->id))->toBeNull()
        ->and(($this->aplicar)(($this->subir)("Descripción;Precio\nCrema;9000\n")))->toBeNull();
});

it('una importación deshecha no es plantilla: vuelve la anterior', function () {
    ($this->primera)();
    Producto::factory()->create(['categoria_id' => $this->panales->id, 'nombre' => 'Pañales etapa 3', 'marca' => null, 'presentacion' => null, 'precio' => '45900.00']);
    $equivocada = ($this->importar)(
        ($this->csv)("Código;Descripción;Precio público;Línea;Costo\n;Pañales etapa 3;45900;Pañales;30000\n"),
        'lista.csv', $this->proveedor->id, 'CSV', ['codigo_barras' => 0, 'nombre' => 1, 'precio' => 4, 'categoria' => 3], $this->panales->id,
    );
    expect(app(ListasSubidas::class)->plantillaDe($this->proveedor->id)->id)->toBe($equivocada->id);

    app(DeshacerImportacion::class)->handle($equivocada->id, $this->administrador->id);

    $aplicada = ($this->aplicar)(($this->subir)("Código;Descripción;Precio público;Línea;Costo\n;Pañales etapa 4;46900;Pañales;31000\n"));
    expect($aplicada->mapeo['precio'])->toBe(2)->and($aplicada->nuevas)->toBe(['Costo']);
});

it('una importación en la que nada se importó no es plantilla', function () {
    ($this->primera)();
    ($this->importar)(($this->csv)("Descripción;Valor\nPañales etapa 3;caro\n"), 'lista.csv', $this->proveedor->id, 'CSV', ['nombre' => 0, 'precio' => 1], $this->panales->id);

    expect(($this->aplicar)(($this->subir)("Código;Descripción;Precio público;Línea\n;Pañales etapa 4;46900;Pañales\n"))->completa())->toBeTrue();
});

it('la plantilla es la última importación terminada del proveedor', function () {
    ($this->primera)();
    ($this->importar)(($this->csv)("EAN;Nombre del producto;Precio\n;Toallas;8000\n"), 'lista.csv', $this->proveedor->id, 'CSV', ['codigo_barras' => 0, 'nombre' => 1, 'precio' => 2], $this->panales->id);

    $aplicada = ($this->aplicar)(($this->subir)("EAN;Nombre del producto;Precio\n;Crema;9000\n"));

    expect($aplicada)->mapeo->toEqual(['codigo_barras' => 0, 'nombre' => 1, 'precio' => 2])->nuevas->toBe([])->desaparecidas->toBe([]);
});

it('si falta un encabezado o hay uno nuevo, lo señala y no lo adivina, aunque el nuevo sea un sinónimo', function () {
    ($this->primera)();
    $aplicada = ($this->aplicar)(($this->subir)("Código;Descripción;Precio de venta;Línea\n;Pañales etapa 4;46900;Pañales\n"));

    expect($aplicada)->mapeo->toEqual(['codigo_barras' => 0, 'nombre' => 1, 'categoria' => 3])
        ->faltan->toBe(['precio' => ['encabezado' => 'Precio público', 'motivo' => PlantillaAplicada::NO_ESTA]])
        ->nuevas->toBe(['Precio de venta'])
        ->and($aplicada->completa())->toBeFalse();
});

it('una columna nueva, aunque no falte nada, se señala: no va sola a la vista previa', function () {
    ($this->primera)();
    $aplicada = ($this->aplicar)(($this->subir)("Código;Descripción;Precio público;Línea;IVA\n;Pañales etapa 4;46900;Pañales;19\n"));

    expect($aplicada)->faltan->toBe([])->nuevas->toBe(['IVA'])->and($aplicada->completa())->toBeFalse();
});

it('una columna que la plantilla conocía, sin asignar, y que ya no viene también se señala', function () {
    ($this->importar)(($this->csv)("Código;Descripción;Precio público;Costo\n;Pañales etapa 3;45900;30000\n"), 'lista.csv', $this->proveedor->id, 'CSV', ['codigo_barras' => 0, 'nombre' => 1, 'precio' => 2], $this->panales->id);

    $aplicada = ($this->aplicar)(($this->subir)("Código;Descripción;Precio público\n;Pañales etapa 4;46900\n"));

    expect($aplicada)->faltan->toBe([])->nuevas->toBe([])->desaparecidas->toBe(['Costo'])->and($aplicada->completa())->toBeFalse();
});

it('un encabezado repetido no se adivina: el dato queda por asignar y se dice por qué', function () {
    ($this->primera)();
    $aplicada = ($this->aplicar)(($this->subir)("Código;Descripción;Precio público;Línea;Descripción\n;Pañales;46900;Pañales;Otra\n"));

    expect($aplicada->faltan)->toBe(['nombre' => ['encabezado' => 'Descripción', 'motivo' => PlantillaAplicada::REPETIDA]])
        ->and($aplicada->mapeo)->not->toHaveKey('nombre');
});

it('un dato cuya columna no tenía encabezado se pide asignarlo: nunca va solo a la vista previa', function () {
    ($this->importar)(($this->csv)("Descripción;;Línea\nPañales etapa 3;45900;Pañales\n"), 'lista.csv', $this->proveedor->id, 'CSV', ['nombre' => 0, 'precio' => 1, 'categoria' => 2]);

    $aplicada = ($this->aplicar)(($this->subir)("Descripción;;Línea\nPañales etapa 4;46900;Pañales\n"));

    expect($aplicada)->faltan->toBe(['precio' => ['encabezado' => '', 'motivo' => PlantillaAplicada::SIN_ENCABEZADO]])
        ->mapeo->toEqual(['nombre' => 0, 'categoria' => 2])
        ->and($aplicada->completa())->toBeFalse();
});

describe('la hoja', function () {
    beforeEach(function () {
        $this->libro = fn (string $hoja): string => ListasDePrueba::xlsx([
            'Medicamentos' => [1 => ['Producto', 'Valor', 'Grupo'], 2 => ['Dolex', 3000, 'Pañales']],
            $hoja => [1 => ['Producto', 'Valor', 'Grupo'], 2 => ['Pañales etapa 3', 45900, 'Pañales']],
        ]);
        ($this->importar)(($this->libro)('Pañales'), 'lista.xlsx', $this->proveedor->id, 'Pañales', ['nombre' => 0, 'precio' => 1, 'categoria' => 2]);
        $this->subirLibro = fn (string $hoja): Importacion => app(SubirLista::class)->handle(($this->libro)($hoja), 'lista.xlsx', $this->administrador->id, $this->proveedor->id);
    });

    it('se abre la misma hoja, aunque cambie de mayúsculas o tildes', function () {
        $aplicada = ($this->aplicar)(($this->subirLibro)('PANALES'));

        expect($aplicada)->hoja->toBe('PANALES')->hojaFalta->toBeNull()->and($aplicada->completa())->toBeTrue();
    });

    it('si el libro ya no trae la hoja, lo dice y no va solo a la vista previa', function () {
        $aplicada = ($this->aplicar)(($this->subirLibro)('Pañales dic'));

        expect($aplicada)->hoja->toBe('Medicamentos')->hojaFalta->toBe('Pañales')->and($aplicada->completa())->toBeFalse();
    });

    it('si la persona elige la hoja que cambió de nombre, la plantilla se pone sobre esa', function () {
        $aplicada = ($this->aplicar)(($this->subirLibro)('Pañales dic'), 'Pañales dic');

        expect($aplicada)->hoja->toBe('Pañales dic')->hojaFalta->toBeNull()->and($aplicada->completa())->toBeTrue();
    });
});

it('la categoría por defecto que ya no se puede usar se señala', function () {
    ($this->primera)();
    $this->panales->forceFill(['activa' => false])->save();

    $aplicada = ($this->aplicar)(($this->subir)("Código;Descripción;Precio público;Línea\n;Pañales etapa 4;46900;Pañales\n"));

    expect($aplicada)->categoriaId->toBeNull()->categoriaPerdida->toBe('Pañales')->and($aplicada->completa())->toBeFalse();
});

it('si la fila de encabezados de la plantilla está vacía en el archivo, dice por qué; con la fila correcta, calza', function () {
    ($this->primera)();
    $nueva = ($this->subir)(";;;\nCódigo;Descripción;Precio público;Línea\n;Pañales etapa 4;46900;Pañales\n");

    $aplicada = ($this->aplicar)($nueva);

    expect($aplicada->aviso)->toContain('La fila 1 está vacía')->and($aplicada->completa())->toBeFalse()
        ->and(($this->aplicar)($nueva, 'CSV', 2)->completa())->toBeTrue();
});

it('el proveedor queda en la importación y en su bitácora', function () {
    $importacion = ($this->primera)();

    expect(RegistroAuditoria::query()->where('accion', 'importacion.terminada')->sole()->despues_json['proveedor_id'])->toBe($this->proveedor->id)
        ->and($importacion->proveedor_id)->toBe($this->proveedor->id);
});

it('un proveedor inactivo o de otra droguería no se puede elegir, al subir ni después', function () {
    $inactivo = Proveedor::factory()->deDrogueria($this->drogueria)->inactivo()->create();
    $ajeno = Proveedor::factory()->deDrogueria(Drogueria::factory()->create())->create();
    enDrogueria($this->drogueria);
    $sinProveedor = app(SubirLista::class)->handle(($this->csv)("Descripción;Precio\nPañales;45900\n"), 'lista.csv', $this->administrador->id);

    foreach ([$inactivo->id, $ajeno->id] as $proveedorId) {
        expect(fn () => app(SubirLista::class)->handle(($this->csv)("Descripción;Precio\nPañales;45900\n"), 'lista.csv', $this->administrador->id, $proveedorId))
            ->toThrow(ListaRechazada::class, 'proveedores de la lista')
            ->and(fn () => app(ElegirProveedorDeLista::class)->handle($sinProveedor->id, $proveedorId, $this->administrador->id))
            ->toThrow(ListaRechazada::class, 'proveedores de la lista');
    }
});

it('Inventario ofrece los proveedores activos de la droguería, por nombre', function () {
    Proveedor::factory()->deDrogueria($this->drogueria)->create(['nombre' => 'Aaa Droguería Mayorista']);
    Proveedor::factory()->deDrogueria($this->drogueria)->inactivo()->create(['nombre' => 'Bbb Inactivo']);
    $ajeno = Proveedor::factory()->deDrogueria(Drogueria::factory()->create())->create(['nombre' => 'Ccc Ajeno']);
    enDrogueria($this->drogueria);

    $proveedores = app(ConsultaProveedores::class);
    expect(array_values($proveedores->activos()))->toBe(['Aaa Droguería Mayorista', 'Distribuidora del Sur'])
        ->and($proveedores->nombre($ajeno->id))->toBeNull()
        ->and($proveedores->nombre($this->proveedor->id))->toBe('Distribuidora del Sur');
});

describe('desde la pantalla', function () {
    it('con el proveedor elegido, la lista llega con las columnas puestas y directo a la vista previa', function () {
        ($this->primera)();
        $archivo = UploadedFile::fake()->createWithContent('lista-noviembre.csv', "Línea;Precio público;Descripción;Código\nPañales;46900;Pañales etapa 4;\n");

        Livewire::actingAs($this->administrador)->test(ImportarLista::class)
            ->assertSee('Distribuidora del Sur')
            ->set('proveedor', (string) $this->proveedor->id)
            ->set('archivo', $archivo)
            ->assertHasNoErrors()
            ->assertSet('mapeo', ['codigo_barras' => '3', 'nombre' => '2', 'precio' => '1', 'categoria' => '0'])
            ->assertSet('categoria', (string) $this->panales->id)
            ->assertSee('como en la última lista de Distribuidora del Sur')
            ->assertDontSee('Sugerimos algunas por su encabezado')
            ->assertSee('$ 46.900');
    });

    it('si el archivo cambió, señala y marca lo que falta, y no muestra la vista previa sola', function () {
        ($this->primera)();
        $archivo = UploadedFile::fake()->createWithContent('lista.csv', "Código;Descripción;Precio de venta;Línea\n;Pañales etapa 4;46900;Pañales\n");

        Livewire::actingAs($this->administrador)->test(ImportarLista::class)
            ->set('proveedor', (string) $this->proveedor->id)
            ->set('archivo', $archivo)
            ->assertSee('pero este archivo cambió')
            ->assertSee('Ya no está la columna «Precio público»: elija cuál es.')
            ->assertSee('Columnas nuevas en esta lista: «Precio de venta»')
            ->assertHasErrors('mapeo.precio')
            ->assertSet('vista', null)
            ->assertSet('mapeo', ['codigo_barras' => '0', 'nombre' => '1', 'categoria' => '3']);
    });

    it('al recargar la página, la plantilla vuelve: no se adivina con los sinónimos', function () {
        ($this->primera)();
        $nueva = ($this->subir)("Código;Descripción;Precio de venta;Línea\n;Pañales etapa 4;46900;Pañales\n");

        Livewire::withQueryParams(['lista' => $nueva->id])->actingAs($this->administrador)->test(ImportarLista::class)
            ->assertSet('mapeo', ['codigo_barras' => '0', 'nombre' => '1', 'categoria' => '3'])
            ->assertSet('proveedor', (string) $this->proveedor->id)
            ->assertSee('Ya no está la columna «Precio público»');
    });

    it('cambiar la fila de encabezados vuelve a poner la plantilla sobre la fila elegida', function () {
        ($this->primera)();
        $archivo = UploadedFile::fake()->createWithContent('lista.csv', "Lista de precios noviembre;;;\nCódigo;Descripción;Precio público;Línea\n;Pañales etapa 4;46900;Pañales\n");

        Livewire::actingAs($this->administrador)->test(ImportarLista::class)
            ->set('proveedor', (string) $this->proveedor->id)
            ->set('archivo', $archivo)
            ->assertSee('pero este archivo cambió')
            ->set('filaEncabezados', '2')
            ->assertSet('mapeo', ['codigo_barras' => '0', 'nombre' => '1', 'precio' => '2', 'categoria' => '3'])
            ->assertSee('como en la última lista de Distribuidora del Sur');
    });

    it('el proveedor se puede elegir después de subir el archivo, y trae su plantilla', function () {
        ($this->primera)();
        $archivo = UploadedFile::fake()->createWithContent('lista.csv', "Código;Descripción;Precio público;Línea\n;Pañales etapa 4;46900;Pañales\n");

        Livewire::actingAs($this->administrador)->test(ImportarLista::class)
            ->set('archivo', $archivo)
            ->assertSet('plantilla', null)
            ->set('proveedor', (string) $this->proveedor->id)
            ->assertHasNoErrors()
            ->assertSet('mapeo', ['codigo_barras' => '0', 'nombre' => '1', 'precio' => '2', 'categoria' => '3'])
            ->assertSee('como en la última lista de Distribuidora del Sur');

        expect(Importacion::query()->latest('id')->first()->proveedor_id)->toBe($this->proveedor->id);
    });

    it('cambiar el mapeo a mano quita el «como en la última lista»', function () {
        ($this->primera)();
        $archivo = UploadedFile::fake()->createWithContent('lista.csv', "Código;Descripción;Precio público;Línea\n;Pañales etapa 4;46900;Pañales\n");

        Livewire::actingAs($this->administrador)->test(ImportarLista::class)
            ->set('proveedor', (string) $this->proveedor->id)
            ->set('archivo', $archivo)
            ->set('mapeo.codigo_barras', '')
            ->assertDontSee('como en la última lista');
    });

    it('sin plantilla, sugiere como siempre', function () {
        $archivo = UploadedFile::fake()->createWithContent('lista.csv', "Descripción;Precio de venta\nPañales;45900\n");

        Livewire::actingAs($this->administrador)->test(ImportarLista::class)
            ->set('proveedor', (string) $this->proveedor->id)
            ->set('archivo', $archivo)
            ->assertSet('plantilla', null)
            ->assertSet('mapeo', ['nombre' => '0', 'precio' => '1'])
            ->assertSee('Sugerimos algunas por su encabezado');
    });

    it('el resultado y las listas recientes dicen de qué proveedor es la lista', function () {
        $importacion = ($this->primera)();

        Livewire::actingAs($this->administrador)->test(ImportarLista::class)
            ->assertSee('Distribuidora del Sur · Importada');
        Livewire::withQueryParams(['lista' => $importacion->id])->actingAs($this->administrador)->test(ImportarLista::class)
            ->assertSee('Proveedor:')
            ->assertSee('Distribuidora del Sur');
    });
});
