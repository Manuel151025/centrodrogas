<?php

use App\Modules\Catalogo\Actions\ActivarProductoDesdeMaestro;
use App\Modules\Catalogo\Actions\CambiarPrecio;
use App\Modules\Catalogo\Exceptions\PrecioRechazado;
use App\Modules\Catalogo\Livewire\ActivarMedicamento;
use App\Modules\Catalogo\Livewire\FichaProducto;
use App\Modules\Catalogo\Livewire\ListaProductos;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Auditoria\Bitacora;
use App\Support\Auditoria\HistorialDeAuditoria;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * Cambiar el precio de un producto (HU-04.4), y la lista y la ficha de
 * productos del panel.
 */

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create(['nombre' => 'Carlos', 'apellidos' => 'Cárdenas']);
    $this->administrador->assignRole(RolBase::Administrador->value);
    $this->administrador->forceFill(['two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();

    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create();
    $this->vendedor->assignRole(RolBase::Vendedor->value);

    $this->losartan = Producto::factory()->deMaestro(CatalogoMaestro::factory()->create([
        'nombre_comercial' => 'LOSARTAN 50 MG', 'condicion_venta' => CondicionVenta::BajoFormula, 'precio_maximo_regulado' => '12000.00',
    ]))->create(['nombre' => 'LOSARTAN 50 MG', 'precio' => '9800.00']);
    $this->panales = Producto::factory()->create(['nombre' => 'Pañales etapa 3', 'precio' => '45900.00']);

    $this->cambiar = fn (Producto $producto, string $precio, ?string $anterior = null, ?User $quien = null, ?int $version = null) => app(CambiarPrecio::class)
        ->handle($producto->id, $version ?? $producto->fresh()->version, $precio, $anterior, ($quien ?? $this->administrador)->id);
});

it('el administrador cambia el precio: sube la versión y la bitácora guarda antes y después (el histórico es la bitácora)', function () {
    $producto = ($this->cambiar)($this->panales, '43900', '45900');

    expect($producto->precio)->toBe('43900.00')
        ->and($producto->precio_anterior)->toBe('45900.00')
        ->and($producto->version)->toBe(1);

    $registro = RegistroAuditoria::query()->where('accion', 'producto.precio_cambiado')->sole();
    expect($registro->user_id)->toBe($this->administrador->id)
        ->and($registro->antes_json)->toEqual(['precio' => '45900.00', 'precio_anterior' => null])
        ->and($registro->despues_json)->toEqual(['precio' => '43900.00', 'precio_anterior' => '45900.00']);
});

it('un precio por encima del máximo regulado se rechaza (R05); el máximo exacto se acepta', function () {
    expect(fn () => ($this->cambiar)($this->losartan, '12000,01'))->toThrow(PrecioRechazado::class, 'supera el precio máximo regulado');
    expect($this->losartan->fresh()->precio)->toBe('9800.00');

    expect(($this->cambiar)($this->losartan, '12000')->precio)->toBe('12000.00');
});

it('un medicamento no lleva precio anterior: es una promoción y el motor la niega (R03)', function () {
    expect(fn () => ($this->cambiar)($this->losartan, '9000', '9800'))->toThrow(PrecioRechazado::class, 'no se anuncia en promoción');
    expect($this->losartan->fresh()->precio_anterior)->toBeNull();
});

it('el precio anterior tiene que ser mayor que el de venta', function (string $anterior) {
    expect(fn () => ($this->cambiar)($this->panales, '45900', $anterior))->toThrow(PrecioRechazado::class, 'mayor que el precio de venta');
})->with(['45900', '40000']);

it('rechaza precios que no son pesos', function (string $precio) {
    expect(fn () => ($this->cambiar)($this->panales, $precio))->toThrow(PrecioRechazado::class);
    expect($this->panales->fresh()->precio)->toBe('45900.00');
})->with(['', '0', '45.900', 'cuarenta', '-100']);

it('si otro guardó antes, la segunda no pisa: avisa el conflicto', function () {
    ($this->cambiar)($this->panales, '44000', version: 0);

    expect(fn () => ($this->cambiar)($this->panales, '30000', version: 0))->toThrow(PrecioRechazado::class, 'Alguien más cambió');
    expect($this->panales->fresh()->precio)->toBe('44000.00');
});

it('guardar el mismo precio no hace nada: ni versión nueva ni bitácora', function () {
    $producto = ($this->cambiar)($this->panales, '45900,00');

    expect($producto->version)->toBe(0)
        ->and(RegistroAuditoria::query()->where('accion', 'producto.precio_cambiado')->count())->toBe(0);
});

it('solo el administrador cambia precios: ni el vendedor, ni el regente, ni una cuenta desactivada', function () {
    $regente = User::factory()->deDrogueria($this->drogueria)->create();
    PersonalSanitario::factory()->for($regente, 'usuario')->create();
    $regente->assignRole(RolBase::DirectorTecnico->value);

    expect(fn () => ($this->cambiar)($this->panales, '1000', quien: $this->vendedor))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->cambiar)($this->panales, '1000', quien: $regente))->toThrow(AuthorizationException::class);

    $this->administrador->forceFill(['activo' => false])->save();
    expect(fn () => ($this->cambiar)($this->panales, '1000'))->toThrow(AuthorizationException::class);

    expect($this->panales->fresh()->precio)->toBe('45900.00');
});

it('el historial de la bitácora trae lo pedido, lo más reciente primero y con el nombre de quien lo hizo', function () {
    ($this->cambiar)($this->panales, '44000');
    ($this->cambiar)($this->panales, '43000');
    ($this->cambiar)($this->losartan, '9500');
    // Otra acción sobre el mismo producto: no es del histórico de precios.
    app(Bitacora::class)->registrar('producto.publicado', $this->administrador->id, 'producto', $this->panales->id, despues: ['publicado' => true]);

    $historial = app(HistorialDeAuditoria::class)->de('producto', $this->panales->id, ['producto.precio_cambiado']);

    expect(array_map(fn ($h) => $h['despues']['precio'], $historial))->toBe(['43000.00', '44000.00'])
        ->and($historial[0]['quien'])->toBe('Carlos Cárdenas');
});

// --- Las pantallas ---------------------------------------------------------------

it('desde la ficha: el administrador cambia el precio y lo ve en el histórico', function () {
    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id])
        ->assertSet('precio', '45900,00')
        ->set('precio', '43900')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSee('Precio guardado.')
        ->assertSee('De $ 45.900 a $ 43.900')
        ->assertSee('Carlos Cárdenas');
});

it('desde la ficha: dos administradores a la vez; el segundo ve el aviso y el precio actual', function () {
    $primero = Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id]);
    $segundo = Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id]);

    $primero->set('precio', '44000')->call('guardar')->assertHasNoErrors();
    $segundo->set('precio', '30000')->call('guardar')
        ->assertHasErrors(['version'])
        ->assertSet('precio', '44000,00');

    expect($this->panales->fresh()->precio)->toBe('44000.00');
});

it('desde la ficha: de un medicamento se ve el texto del INVIMA, sin campos para cambiarlo ni precio anterior', function () {
    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->losartan->id])
        ->assertSee('LOSARTAN 50 MG')
        ->assertSee('Estos datos vienen del INVIMA')
        ->assertSee('Precio máximo regulado: $ 12.000')
        ->assertDontSeeHtml('id="precioAnterior"');
});

it('desde la ficha: el vendedor ve el producto y su precio, pero no el formulario; si llama la acción, 403', function () {
    Livewire::actingAs($this->vendedor)->test(FichaProducto::class, ['producto' => $this->panales->id])
        ->assertSee('$ 45.900')
        ->assertSee('El precio lo cambia el administrador')
        ->assertDontSeeHtml('wire:submit="guardar"')
        ->set('precio', '1000')
        ->call('guardar')
        ->assertForbidden();

    expect($this->panales->fresh()->precio)->toBe('45900.00');
});

it('la lista busca por nombre o CUM y lleva a la ficha', function () {
    $cum = $this->losartan->maestro->cum;

    Livewire::actingAs($this->vendedor)->test(ListaProductos::class)
        ->set('buscar', 'pañales')->assertSee('Pañales etapa 3')->assertDontSee('LOSARTAN 50 MG')
        ->set('buscar', substr($cum, 0, 6))->assertSee('LOSARTAN 50 MG')
        ->assertSeeHtml(route('panel.productos.ficha', $this->losartan->id));
});

it('la lista y la ficha las ve quien ve productos; el domiciliario recibe 403; un producto de otra droguería, 404', function () {
    $domiciliario = User::factory()->deDrogueria($this->drogueria)->create();
    $domiciliario->assignRole(RolBase::Domiciliario->value);
    $ajeno = Producto::factory()->deDrogueria(Drogueria::factory()->create(['activa' => false]))->create();

    $this->actingAs($this->vendedor)->get('/panel/productos')->assertOk();
    $this->actingAs($this->vendedor)->get("/panel/productos/{$this->panales->id}")->assertOk();
    $this->actingAs($domiciliario)->get('/panel/productos')->assertForbidden();
    $this->actingAs($this->administrador)->get("/panel/productos/{$ajeno->id}")->assertNotFound();
});

it('al activar, un medicamento ya activo lleva a su ficha (HU-04.1, criterio 5)', function () {
    Livewire::actingAs($this->administrador)->test(ActivarMedicamento::class)
        ->set('buscar', 'losartan')
        ->assertSeeHtml(route('panel.productos.ficha', $this->losartan->id))
        ->assertSee('Ya activo: ver');
});

// --- Lo que encontró la revisión -------------------------------------------------

it('el historial busca por el índice: compara modelo_id como texto, que es su tipo', function () {
    ($this->cambiar)($this->panales, '44000');
    $bindings = [];
    DB::listen(function ($q) use (&$bindings) {
        if (str_contains($q->sql, 'from `auditoria`')) {
            $bindings = $q->bindings;
        }
    });

    app(HistorialDeAuditoria::class)->de('producto', $this->panales->id, ['producto.precio_cambiado']);

    expect($bindings)->toContain((string) $this->panales->id)
        ->and(in_array($this->panales->id, $bindings, true))->toBeFalse();
});

it('el historial de otra droguería no se ve, aunque tenga el mismo id de producto', function () {
    $otra = Drogueria::factory()->create(['activa' => false]);
    enDrogueria($otra);
    app(Bitacora::class)->registrar('producto.precio_cambiado', null, 'producto', $this->panales->id, despues: ['precio' => '1.00']);

    enDrogueria($this->drogueria);
    expect(app(HistorialDeAuditoria::class)->de('producto', $this->panales->id, ['producto.precio_cambiado']))->toBe([]);
});

it('reactivar un medicamento borrado sube su versión: una ficha abierta antes no pisa el precio nuevo', function () {
    $version = $this->losartan->fresh()->version;
    $this->losartan->delete();

    $restaurado = app(ActivarProductoDesdeMaestro::class)->handle($this->losartan->catalogo_maestro_id, '9500', $this->administrador->id);

    expect($restaurado->version)->toBe($version + 1)
        ->and(fn () => ($this->cambiar)($this->losartan, '9000', version: $version))->toThrow(PrecioRechazado::class, 'Alguien más cambió');
});

it('desde la ficha: un medicamento con un precio anterior heredado se guarda, y queda sin él', function () {
    $this->losartan->forceFill(['precio_anterior' => '11000.00'])->save();

    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->losartan->id])
        ->assertSet('precioAnterior', '')
        ->set('precio', '9500')
        ->call('guardar')
        ->assertHasNoErrors();

    expect($this->losartan->fresh()->precio_anterior)->toBeNull();
});

it('desde la ficha: guardar sin cambiar nada lo dice, en vez de «guardado»', function () {
    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id])
        ->call('guardar')
        ->assertSee('No había cambios que guardar.')
        ->assertDontSee('Precio guardado.');
});

it('desde la ficha: en un conflicto, el aviso recuerda el precio que la persona había escrito', function () {
    $segundo = Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id]);
    ($this->cambiar)($this->panales, '44000');

    $segundo->set('precio', '30000')->call('guardar')->assertSee('Usted había escrito $ 30000.');
});

it('desde la ficha: un medicamento sin precio máximo o por clasificar lo avisa', function () {
    $sinMaximo = Producto::factory()->deMaestro(CatalogoMaestro::factory()->create(['precio_maximo_regulado' => null]))->create();
    $porClasificar = Producto::factory()->deMaestro(CatalogoMaestro::factory()->porClasificar()->create())->create();

    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $sinMaximo->id])->assertSee('todavía no tiene precio máximo regulado');
    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $porClasificar->id])->assertSee('Está por clasificar');
});

it('un número enorme en la dirección da 404, no un error del servidor', function () {
    $this->actingAs($this->administrador)->get('/panel/productos/99999999999999999999')->assertNotFound();
});
