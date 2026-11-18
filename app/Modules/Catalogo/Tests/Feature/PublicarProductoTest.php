<?php

use App\Modules\Catalogo\Actions\ClasificarMedicamento;
use App\Modules\Catalogo\Actions\PublicarProducto;
use App\Modules\Catalogo\Consultas\DatosParaElMotor;
use App\Modules\Catalogo\Exceptions\PublicacionRechazada;
use App\Modules\Catalogo\Livewire\FichaProducto;
use App\Modules\Catalogo\Livewire\ListaProductos;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * Publicar un producto en la tienda, y destacarlo (HU-04.5, R01, R03, R05).
 */

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);
    $this->administrador->forceFill(['two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();

    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create();
    $this->vendedor->assignRole(RolBase::Vendedor->value);

    $this->medicamento = fn (CondicionVenta $condicion, array $maestro = [], array $producto = []) => Producto::factory()
        ->deMaestro(CatalogoMaestro::factory()->condicion($condicion)->create($maestro))->create($producto);
    $this->panales = Producto::factory()->create(['nombre' => 'Pañales etapa 3']);

    $this->publicar = fn (Producto $producto, bool $publicado = true, bool $destacable = false, ?User $quien = null) => app(PublicarProducto::class)
        ->handle($producto->id, $producto->fresh()->version, $publicado, $destacable, ($quien ?? $this->administrador)->id);
});

it('un no farmacéutico se publica y se destaca; la bitácora guarda antes y después', function () {
    $producto = ($this->publicar)($this->panales, true, true);

    expect($producto->publicado)->toBeTrue()->and($producto->destacable)->toBeTrue()->and($producto->version)->toBe(1)
        ->and(RegistroAuditoria::query()->where('accion', 'producto.publicacion_cambiada')->sole()->despues_json)->toEqual(['publicado' => true, 'destacable' => true]);
});

it('un medicamento bajo fórmula o de venta libre se publica, pero no se destaca (R03)', function (CondicionVenta $condicion) {
    $producto = ($this->medicamento)($condicion);

    expect(($this->publicar)($producto)->publicado)->toBeTrue();

    try {
        ($this->publicar)($producto, true, true);
        $this->fail('Debió negarse.');
    } catch (PublicacionRechazada $rechazo) {
        expect($rechazo->campo)->toBe('destacable')->and($rechazo->regla)->toBe('R03');
    }
    expect($producto->fresh()->destacable)->toBeFalse();
})->with([CondicionVenta::BajoFormula, CondicionVenta::VentaLibre]);

it('un medicamento de control especial no se publica: mensaje claro, y el intento queda en la bitácora (R01)', function () {
    $producto = ($this->medicamento)(CondicionVenta::ControlEspecial);

    expect(fn () => ($this->publicar)($producto))->toThrow(PublicacionRechazada::class, 'control especial');

    expect($producto->fresh()->publicado)->toBeFalse()
        ->and(RegistroAuditoria::query()->where('accion', 'producto.publicacion_negada')->sole()->despues_json)->toEqual(['campo' => 'publicado', 'regla' => 'R01']);
});

it('no se publica lo que está por clasificar ni lo que supera el precio máximo (R05)', function () {
    $porClasificar = Producto::factory()->deMaestro(CatalogoMaestro::factory()->porClasificar()->create())->create();
    $caro = ($this->medicamento)(CondicionVenta::BajoFormula, ['precio_maximo_regulado' => '10000.00'], ['precio' => '12000.00']);

    expect(fn () => ($this->publicar)($porClasificar))->toThrow(PublicacionRechazada::class, 'por clasificar')
        ->and(fn () => ($this->publicar)($caro))->toThrow(PublicacionRechazada::class, 'precio máximo');

    expect(RegistroAuditoria::query()->where('accion', 'producto.publicacion_negada')->orderBy('id')->pluck('despues_json')->pluck('regla')->all())->toBe(['SIN_CLASIFICAR', 'R05']);
});

it('retirarlo de la tienda le quita el destacado', function () {
    ($this->publicar)($this->panales, true, true);

    $retirado = ($this->publicar)($this->panales, false, true);

    expect($retirado->publicado)->toBeFalse()->and($retirado->destacable)->toBeFalse();
});

it('si otro guardó antes, no pisa; guardar lo mismo no hace nada', function () {
    ($this->publicar)($this->panales);

    expect(fn () => app(PublicarProducto::class)->handle($this->panales->id, 0, false, false, $this->administrador->id))->toThrow(PublicacionRechazada::class, 'Alguien más cambió');
    expect(($this->publicar)($this->panales)->version)->toBe(1)
        ->and(RegistroAuditoria::query()->where('accion', 'producto.publicacion_cambiada')->count())->toBe(1);
});

it('solo el administrador publica; el vendedor no', function () {
    expect(fn () => ($this->publicar)($this->panales, quien: $this->vendedor))->toThrow(AuthorizationException::class);
    expect($this->panales->fresh()->publicado)->toBeFalse();
});

// --- La pantalla -------------------------------------------------------------------

it('desde la ficha: el administrador publica y destaca un pañal', function () {
    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id])
        ->set('publicado', true)->set('destacable', true)
        ->call('publicar')
        ->assertHasNoErrors()
        ->assertSee('Publicado en la tienda.');

    expect($this->panales->fresh()->destacable)->toBeTrue();
});

it('desde la ficha: un medicamento de control especial no se publica, y la casilla vuelve a como estaba', function () {
    $producto = ($this->medicamento)(CondicionVenta::ControlEspecial);

    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $producto->id])
        ->assertDontSeeHtml('id="destacable"')
        ->assertSee('solo aparece cuando el cliente lo busca')
        ->set('publicado', true)
        ->call('publicar')
        ->assertHasErrors(['publicado'])
        ->assertSee('Es de control especial')
        ->assertSet('publicado', false);
});

it('desde la ficha: el vendedor ve si está publicado, sin poder cambiarlo', function () {
    Livewire::actingAs($this->vendedor)->test(FichaProducto::class, ['producto' => $this->panales->id])
        ->assertSee('Sin publicar')
        ->assertDontSeeHtml('wire:submit="publicar"')
        ->set('publicado', true)
        ->call('publicar')
        ->assertForbidden();
});

it('la lista filtra los medicamentos con el precio por encima del máximo', function () {
    ($this->medicamento)(CondicionVenta::BajoFormula, ['nombre_comercial' => 'CARO 50 MG', 'precio_maximo_regulado' => '10000.00'], ['precio' => '12000.00']);
    ($this->medicamento)(CondicionVenta::BajoFormula, ['nombre_comercial' => 'JUSTO 50 MG', 'precio_maximo_regulado' => '10000.00'], ['precio' => '10000.00']);
    ($this->medicamento)(CondicionVenta::BajoFormula, ['nombre_comercial' => 'SIN MAXIMO 50 MG', 'precio_maximo_regulado' => null], ['precio' => '99000.00']);

    Livewire::actingAs($this->administrador)->test(ListaProductos::class)
        ->set('sobreElMaximo', true)
        ->assertSee('CARO 50 MG')
        ->assertDontSee('JUSTO 50 MG')
        ->assertDontSee('SIN MAXIMO 50 MG')
        ->assertDontSee('Pañales etapa 3');
});

// --- Lo que encontró la revisión -------------------------------------------------

function regenteDe(Drogueria $drogueria): User
{
    $regente = User::factory()->deDrogueria($drogueria)->create();
    PersonalSanitario::factory()->for($regente, 'usuario')->create();
    $regente->assignRole(RolBase::DirectorTecnico->value);

    return $regente;
}

it('si el regente reclasifica un medicamento publicado como control especial, sale de la tienda en todas las droguerías, con constancia en cada una', function () {
    $regente = regenteDe($this->drogueria);
    $producto = ($this->medicamento)(CondicionVenta::VentaLibre);
    ($this->publicar)($producto);
    $otra = Drogueria::factory()->create(['activa' => false]);
    $deLaOtra = Producto::factory()->deDrogueria($otra)->deMaestro($producto->maestro)->publicado()->create();

    app(ClasificarMedicamento::class)->handle(
        $producto->catalogo_maestro_id, $producto->maestro->fresh()->version, CondicionVenta::ControlEspecial, false, null, $regente->id,
    );

    expect($producto->fresh()->publicado)->toBeFalse()
        ->and(Producto::withoutGlobalScopes()->find($deLaOtra->id)->publicado)->toBeFalse();

    $constancias = RegistroAuditoria::withoutGlobalScopes()->where('accion', 'producto.retirado_de_la_tienda')->orderBy('id')->get();
    expect($constancias->pluck('drogueria_id')->sort()->values()->all())->toBe(collect([$this->drogueria->id, $otra->id])->sort()->values()->all())
        ->and($constancias->first()->despues_json['regla'])->toBe('R01')
        ->and($constancias->first()->user_id)->toBe($regente->id);
});

it('si el regente baja el máximo por debajo del precio, sale de la tienda; si queda por encima del precio, sigue publicado', function () {
    $regente = regenteDe($this->drogueria);
    $caro = ($this->medicamento)(CondicionVenta::BajoFormula, [], ['precio' => '12000.00']);
    $barato = ($this->medicamento)(CondicionVenta::BajoFormula, [], ['precio' => '8000.00']);
    ($this->publicar)($caro);
    ($this->publicar)($barato);

    foreach ([$caro, $barato] as $producto) {
        app(ClasificarMedicamento::class)->handle(
            $producto->catalogo_maestro_id, $producto->maestro->fresh()->version, CondicionVenta::BajoFormula, false, '10000', $regente->id,
        );
    }

    expect($caro->fresh()->publicado)->toBeFalse()->and($barato->fresh()->publicado)->toBeTrue();
});

it('retirar de la tienda siempre se puede, aunque el motor ya no deje publicarlo', function () {
    $producto = ($this->medicamento)(CondicionVenta::ControlEspecial, [], ['publicado' => true]);
    $producto->forceFill(['publicado' => true])->save();

    expect(($this->publicar)($producto, false)->publicado)->toBeFalse();
});

it('un conflicto de versión o la falta de permisos no se registran como intento negado; negar el destacado sí', function () {
    ($this->publicar)($this->panales);
    try {
        app(PublicarProducto::class)->handle($this->panales->id, 0, false, false, $this->administrador->id);
    } catch (PublicacionRechazada) {
    }
    try {
        ($this->publicar)($this->panales, quien: $this->vendedor);
    } catch (AuthorizationException) {
    }
    expect(RegistroAuditoria::query()->where('accion', 'producto.publicacion_negada')->count())->toBe(0);

    $medicamento = ($this->medicamento)(CondicionVenta::VentaLibre);
    try {
        ($this->publicar)($medicamento, true, true);
    } catch (PublicacionRechazada) {
    }
    expect(RegistroAuditoria::query()->where('accion', 'producto.publicacion_negada')->sole()->despues_json)->toEqual(['campo' => 'destacable', 'regla' => 'R03']);
});

it('la traducción para el motor falla cerrado si no recibe el maestro del medicamento', function () {
    $producto = ($this->medicamento)(CondicionVenta::BajoFormula);

    expect(fn () => DatosParaElMotor::de($producto, null))->toThrow(LogicException::class, 'no corresponden');
});

it('desde la ficha: publicar no borra un precio escrito sin guardar, y el aviso dice qué cambió', function () {
    ($this->publicar)($this->panales);

    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id])
        ->set('precio', '12345')
        ->set('destacable', true)
        ->call('publicar')
        ->assertSee('Destacado en la tienda.')
        ->assertSet('precio', '12345')
        ->assertSee('Publicado en la tienda');
});

it('desde la ficha: el histórico muestra cuándo se publicó', function () {
    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id])
        ->set('publicado', true)
        ->call('publicar');

    // Al abrir la ficha de nuevo, el histórico lo cuenta.
    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id])
        ->assertSeeInOrder(['Histórico', 'Publicado en la tienda']);
});

it('desde la ficha: si algo quedó marcado como publicado sin poder estarlo, lo avisa', function () {
    $producto = ($this->medicamento)(CondicionVenta::ControlEspecial);
    $producto->forceFill(['publicado' => true])->save();

    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $producto->id])
        ->assertSee('la tienda no lo muestra');
});

it('desde la ficha: si el motor niega publicar, el precio escrito sin guardar tampoco se pierde', function () {
    $producto = ($this->medicamento)(CondicionVenta::ControlEspecial);

    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $producto->id])
        ->set('precio', '12345')
        ->set('publicado', true)
        ->call('publicar')
        ->assertHasErrors(['publicado'])
        ->assertSet('precio', '12345');
});
