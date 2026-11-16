<?php

use App\Modules\Catalogo\Actions\ActivarProductoDesdeMaestro;
use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Exceptions\ActivacionRechazada;
use App\Modules\Catalogo\Livewire\ActivarMedicamento as PantallaActivar;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Dispensacion\Contracts\DatosProducto;
use App\Modules\Dispensacion\MotorReglasDispensacion;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Modules\Shared\Valores\Pesos;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * El administrador activa un medicamento del maestro con su precio (HU-04.1).
 */

beforeEach(function () {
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

    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create();
    $this->vendedor->assignRole(RolBase::Vendedor->value);

    $this->losartan = CatalogoMaestro::factory()->create([
        'nombre_comercial' => 'LOSARTAN 50 MG', 'principio_activo' => 'LOSARTAN POTASICO', 'concentracion' => '50 mg',
        'laboratorio' => 'Genfar', 'presentacion_comercial' => 'CAJA X 30 TABLETAS RECUBIERTAS',
        'condicion_venta' => CondicionVenta::BajoFormula, 'precio_maximo_regulado' => '12000.00',
    ]);

    $this->activar = fn (string $precio, ?int $userId = null, ?CatalogoMaestro $maestro = null) => app(ActivarProductoDesdeMaestro::class)
        ->handle(($maestro ?? $this->losartan)->id, $precio, $userId ?? $this->administrador->id);
});

it('activa el medicamento con su precio, enlazado al maestro y con quién lo activó', function () {
    $producto = ($this->activar)('9800');

    expect($producto->catalogo_maestro_id)->toBe($this->losartan->id)
        ->and($producto->precio)->toBe('9800.00')
        ->and($producto->created_by)->toBe($this->administrador->id)
        ->and($producto->drogueria_id)->toBe($this->drogueria->id)
        ->and($producto->publicado)->toBeFalse()
        ->and(RegistroAuditoria::query()->where('accion', 'producto.activado')->sole()->despues_json)
        ->toEqual(['catalogo_maestro_id' => $this->losartan->id, 'precio' => '9800.00']);
});

it('el texto es el del maestro, la única fuente (R04): el producto no guarda marca ni presentación propias', function () {
    $producto = ($this->activar)('9800');

    expect($producto->nombre)->toBe('LOSARTAN 50 MG')
        ->and($producto->marca)->toBeNull()
        ->and($producto->presentacion)->toBeNull();

    // Si el INVIMA cambia el nombre, el contrato ya lo dice: lee el maestro.
    $this->losartan->update(['nombre_comercial' => 'LOSARTAN POTASICO 50 MG']);
    expect(app(ConsultaCatalogo::class)->producto($producto->id)->nombre)->toBe('LOSARTAN POTASICO 50 MG');
});

it('la categoría de los medicamentos no puede volverse navegable, ni crearse así', function () {
    $categoria = ($this->activar)('9800')->categoria;

    expect(fn () => $categoria->update(['navegable' => true]))->toThrow(LogicException::class, 'no puede ser navegable')
        ->and(fn () => Categoria::factory()->create(['slug' => 'medicamentos', 'navegable' => true, 'drogueria_id' => Drogueria::factory()->create()->id]))
        ->toThrow(LogicException::class);
});

it('un choque de unicidad que no es del medicamento no se disfraza de «ya activo»', function () {
    Producto::factory()->create(['slug' => Str::slug($this->losartan->nombre_comercial).'-'.$this->losartan->cum]);

    expect(fn () => ($this->activar)('9800'))->toThrow(UniqueConstraintViolationException::class);
});

it('va a la categoría «Medicamentos», oculta, que se crea una sola vez', function () {
    $otro = CatalogoMaestro::factory()->create();

    $uno = ($this->activar)('9800');
    $dos = ($this->activar)('5000', maestro: $otro);

    $categoria = Categoria::query()->where('slug', 'medicamentos')->sole();

    expect($uno->categoria_id)->toBe($categoria->id)
        ->and($dos->categoria_id)->toBe($categoria->id)
        ->and($categoria->navegable)->toBeFalse();
});

it('rechaza un precio por encima del máximo regulado (R05), y dice cuál es', function () {
    expect(fn () => ($this->activar)('12000.01'))->toThrow(ActivacionRechazada::class, '$ 12.000');

    expect(Producto::count())->toBe(0);

    ($this->activar)('12000');
    expect(Producto::count())->toBe(1);
});

it('rechaza un precio que no es un valor en pesos', function (string $precio) {
    expect(fn () => ($this->activar)($precio))->toThrow(ActivacionRechazada::class, 'precio de venta');
})->with(['', '0', '12,500', 'nueve mil', '-5']);

it('acepta la coma decimal del teclado en español', function () {
    expect(($this->activar)('9800,50')->precio)->toBe('9800.50');
});

it('lo que está por clasificar se activa, y el motor no deja publicarlo ni venderlo', function () {
    $sinClasificar = CatalogoMaestro::factory()->porClasificar()->create(['precio_maximo_regulado' => null]);

    $producto = ($this->activar)('5000', maestro: $sinClasificar);
    $datos = app(ConsultaCatalogo::class)->producto($producto->id);
    $motor = app(MotorReglasDispensacion::class);
    $paraElMotor = new DatosProducto($datos->id, $datos->esMedicamento, $datos->condicionVenta, $datos->clasificado, Pesos::desde($datos->precio), null);

    expect(Producto::find($producto->id))->not->toBeNull()
        ->and($motor->puedePublicarse($paraElMotor)->codigoRegla)->toBe('SIN_CLASIFICAR')
        ->and($motor->puedeAgregarseAlCarrito($paraElMotor, 1, 10)->codigoRegla)->toBe('SIN_CLASIFICAR');
});

it('uno ya activo no se activa dos veces: dice cuál es', function () {
    $producto = ($this->activar)('9800');

    try {
        ($this->activar)('9900');
        $this->fail('Debió rechazarse');
    } catch (ActivacionRechazada $rechazo) {
        expect($rechazo->productoId)->toBe($producto->id);
    }

    expect(Producto::count())->toBe(1);
});

it('la base no admite dos productos del mismo maestro en una droguería, ni escribiendo a mano', function () {
    $producto = ($this->activar)('9800');
    $fila = collect(DB::table('productos')->where('id', $producto->id)->first())->except(['id', 'slug_vigente'])->all();

    expect(fn () => DB::table('productos')->insert([...$fila, 'slug' => 'otro-slug']))->toThrow(QueryException::class, 'productos_un_maestro_por_drogueria');
});

it('activar de nuevo uno borrado lo restaura como nuevo: sin publicar, sin destacar y sin precio anterior', function () {
    $producto = ($this->activar)('9800');
    $producto->forceFill(['publicado' => true, 'destacable' => true, 'precio_anterior' => '20000.00', 'permite_domicilio' => false])->save();
    $producto->delete();

    $restaurado = ($this->activar)('9500');

    expect($restaurado->id)->toBe($producto->id)
        ->and($restaurado->trashed())->toBeFalse()
        ->and($restaurado->precio)->toBe('9500.00')
        ->and($restaurado->publicado)->toBeFalse()
        ->and($restaurado->destacable)->toBeFalse()
        ->and($restaurado->precio_anterior)->toBeNull()
        ->and($restaurado->permite_domicilio)->toBeTrue()
        ->and(RegistroAuditoria::query()->where('accion', 'producto.reactivado')->count())->toBe(1);
});

it('una cuenta desactivada no firma, aunque tenga el rol', function () {
    $this->administrador->forceFill(['activo' => false])->save();

    expect(fn () => ($this->activar)('9800'))->toThrow(AuthorizationException::class);
});

it('solo el administrador activa: ni el vendedor ni el regente ponen precios', function () {
    $regente = User::factory()->deDrogueria($this->drogueria)->create();
    PersonalSanitario::factory()->for($regente, 'usuario')->create();
    $regente->assignRole(RolBase::DirectorTecnico->value);

    expect(fn () => ($this->activar)('9800', $this->vendedor->id))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->activar)('9800', $regente->id))->toThrow(AuthorizationException::class);

    expect(Producto::count())->toBe(0);
});

// --- La pantalla ----------------------------------------------------------------

it('desde la pantalla: buscar, elegir y activar', function () {
    Livewire::actingAs($this->administrador)->test(PantallaActivar::class)
        ->set('buscar', 'losartn')
        ->assertSee('LOSARTAN 50 MG')->assertSee('LOSARTAN POTASICO')
        ->call('elegir', $this->losartan->id)
        ->assertSee('Precio máximo regulado: $ 12.000')
        ->set('precio', '9800')
        ->call('activar')
        ->assertHasNoErrors()
        ->assertSee('Activado: LOSARTAN 50 MG, a $ 9.800.')
        ->assertSee('Ya activo');

    expect(Producto::sole()->precio)->toBe('9800.00');
});

it('desde la pantalla: el precio por encima del máximo se muestra como error del campo', function () {
    Livewire::actingAs($this->administrador)->test(PantallaActivar::class)
        ->set('buscar', 'losartan')->call('elegir', $this->losartan->id)
        ->set('precio', '15000')->call('activar')
        ->assertHasErrors(['precio']);

    expect(Producto::count())->toBe(0);
});

it('desde la pantalla: lo ya activo se marca y no se puede elegir', function () {
    ($this->activar)('9800');

    Livewire::actingAs($this->administrador)->test(PantallaActivar::class)
        ->set('buscar', 'losartan')
        ->assertSee('Ya activo')
        ->assertDontSee('Elegir');
});

it('desde la pantalla: sin resultados, sugiere probar con menos palabras', function () {
    Livewire::actingAs($this->administrador)->test(PantallaActivar::class)
        ->set('buscar', 'losartan caja grande')
        ->assertSee('Prueba con menos palabras');
});

it('el administrador ve la pantalla; el vendedor recibe 403 y queda en la bitácora', function () {
    $this->actingAs($this->administrador)->get('/panel/productos/activar')->assertOk()->assertSee('Buscar en el maestro');

    $this->actingAs($this->vendedor)->get('/panel/productos/activar')->assertForbidden();
    expect(RegistroAuditoria::query()->where('accion', 'usuario.acceso_denegado')->sole()->user_id)->toBe($this->vendedor->id);
});

it('un vendedor no puede ni montar la pantalla', function () {
    Livewire::actingAs($this->vendedor)->test(PantallaActivar::class)->assertForbidden();
});

it('el elegido no se puede cambiar desde el navegador', function () {
    expect(fn () => Livewire::actingAs($this->administrador)->test(PantallaActivar::class)->set('elegido', $this->losartan->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});
