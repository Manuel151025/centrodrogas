<?php

use App\Modules\Catalogo\Actions\AsociarCodigoDeBarras;
use App\Modules\Catalogo\Actions\QuitarCodigoDeBarras;
use App\Modules\Catalogo\Contracts\CodigoRechazado;
use App\Modules\Catalogo\Contracts\CodigosDeBarras;
use App\Modules\Catalogo\Contracts\EstadoDeCodigo;
use App\Modules\Catalogo\Data\Gtin;
use App\Modules\Catalogo\Livewire\ListaCodigosDeBarras;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * Códigos de barras aprendidos (HU-03.4).
 */

/** Un EAN-13 válido a partir de doce números. */
function ean(string $doce): string
{
    return $doce.Gtin::digitoDeControl($doce);
}

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create(['nombre' => 'Marta', 'apellidos' => 'Rojas']);
    $this->vendedor->assignRole(RolBase::Vendedor->value);

    $this->regente = User::factory()->deDrogueria($this->drogueria)->create();
    PersonalSanitario::factory()->for($this->regente, 'usuario')->create();
    $this->regente->assignRole(RolBase::DirectorTecnico->value);
    $this->regente->forceFill(['two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();

    $this->losartan = Producto::factory()->deMaestro(CatalogoMaestro::factory()->create(['nombre_comercial' => 'LOSARTAN 50 MG']))->create(['nombre' => 'LOSARTAN 50 MG']);
    $this->panales = Producto::factory()->create(['nombre' => 'Pañales etapa 3']);
    $this->codigos = app(CodigosDeBarras::class);
    $this->asociar = fn (string $codigo, Producto $producto, ?User $quien = null) => app(AsociarCodigoDeBarras::class)->handle($codigo, $producto->id, ($quien ?? $this->vendedor)->id);
});

it('un código que nadie conoce se reporta como desconocido; uno mal leído, como inválido', function () {
    expect($this->codigos->buscar(ean('770200102351'))->estado)->toBe(EstadoDeCodigo::Desconocido)
        ->and($this->codigos->buscar('7702001023519')->estado)->toBe(EstadoDeCodigo::Invalido);
});

it('un medicamento se asocia por su maestro y un pañal por el producto; con quién lo asoció y en la bitácora', function () {
    $med = ($this->asociar)(ean('770200102351'), $this->losartan);
    $pan = ($this->asociar)(ean('770700000001'), $this->panales);

    expect([$med->catalogo_maestro_id, $med->producto_id])->toBe([$this->losartan->catalogo_maestro_id, null])
        ->and([$pan->catalogo_maestro_id, $pan->producto_id])->toBe([null, $this->panales->id])
        ->and($med->asociado_por)->toBe($this->vendedor->id)
        ->and(RegistroAuditoria::query()->where('accion', 'codigo_barras.asociado')->count())->toBe(2);
});

it('la segunda vez, el código identifica el producto sin preguntar', function () {
    ($this->asociar)(ean('770200102351'), $this->losartan);
    ($this->asociar)(ean('770700000001'), $this->panales);

    expect($this->codigos->buscar(ean('770200102351'))->producto->id)->toBe($this->losartan->id)
        ->and($this->codigos->buscar(' '.ean('770700000001').' ')->producto->id)->toBe($this->panales->id);
});

it('el código de un pañal retirado del catálogo lo dice con su nombre, y no se puede pasar a otro producto sin que lo quiten', function () {
    ($this->asociar)(ean('770700000001'), $this->panales);
    $reemplazo = Producto::factory()->create(['nombre' => 'Pañales etapa 3 nuevos']);
    $this->panales->delete();

    $resultado = $this->codigos->buscar(ean('770700000001'));
    expect($resultado->estado)->toBe(EstadoDeCodigo::NoDisponible)
        ->and($resultado->descripcion)->toContain('«Pañales etapa 3»')->toContain('se retiró del catálogo');

    expect(fn () => ($this->asociar)(ean('770700000001'), $reemplazo))->toThrow(CodigoRechazado::class, 'ya es de «Pañales etapa 3»');
});

it('el mismo artículo leído como UPC-A o como EAN-13 con cero es el mismo código', function () {
    ($this->asociar)('036000291452', $this->panales);

    expect($this->codigos->buscar('0036000291452')->producto->id)->toBe($this->panales->id)
        ->and(fn () => ($this->asociar)('0036000291452', $this->losartan))->toThrow(CodigoRechazado::class, 'ya es de')
        ->and(CodigoBarras::count())->toBe(1);
});

// Dos personas asociando el mismo código a la vez: tests/Concurrencia/AsociacionConcurrenteTest.php,
// con procesos reales (dentro de la transacción de una prueba, la fila del otro no se puede simular).

it('el código de un medicamento sigue sirviendo si el producto se borra y se vuelve a activar; mientras no esté activo, lo dice', function () {
    ($this->asociar)(ean('770200102351'), $this->losartan);
    $this->losartan->delete();

    $mientras = $this->codigos->buscar(ean('770200102351'));
    expect($mientras->estado)->toBe(EstadoDeCodigo::NoDisponible)->and($mientras->descripcion)->toContain('LOSARTAN 50 MG');

    $this->losartan->restore();
    expect($this->codigos->buscar(ean('770200102351'))->producto->id)->toBe($this->losartan->id);
});

it('un código ya asociado a otro producto se rechaza y dice de cuál; al mismo, no pasa nada', function () {
    ($this->asociar)(ean('770200102351'), $this->losartan);

    expect(fn () => ($this->asociar)(ean('770200102351'), $this->panales))->toThrow(CodigoRechazado::class, 'ya es de «LOSARTAN 50 MG»');
    expect(($this->asociar)(ean('770200102351'), $this->losartan)->catalogo_maestro_id)->toBe($this->losartan->catalogo_maestro_id)
        ->and(CodigoBarras::count())->toBe(1);
});

it('no asocia un código mal leído ni a un producto de otra droguería', function () {
    $ajeno = Producto::factory()->deDrogueria(Drogueria::factory()->create())->create();

    expect(fn () => ($this->asociar)('7702001023519', $this->losartan))->toThrow(CodigoRechazado::class, 'no se leyó bien')
        ->and(fn () => ($this->asociar)(ean('770200102351'), $ajeno))->toThrow(CodigoRechazado::class, 'de esta droguería');
});

it('asocia quien recibe mercancía: ni el domiciliario ni una cuenta desactivada', function () {
    $domiciliario = User::factory()->deDrogueria($this->drogueria)->create();
    $domiciliario->assignRole(RolBase::Domiciliario->value);

    expect(fn () => ($this->asociar)(ean('770200102351'), $this->losartan, $domiciliario))->toThrow(AuthorizationException::class);
    $this->vendedor->forceFill(['activo' => false])->save();
    expect(fn () => ($this->asociar)(ean('770200102351'), $this->losartan))->toThrow(AuthorizationException::class);
});

it('el mismo código en otra droguería es otra asociación: lo que aprende una no cambia lo de la otra', function () {
    ($this->asociar)(ean('770200102351'), $this->losartan);

    $otra = Drogueria::factory()->create();
    enDrogueria($otra);
    expect(app(CodigosDeBarras::class)->buscar(ean('770200102351'))->estado)->toBe(EstadoDeCodigo::Desconocido);
});

it('la base exige un solo destino y un código por droguería', function () {
    $codigo = ($this->asociar)(ean('770200102351'), $this->losartan);
    $fila = collect(DB::table('codigos_barras')->where('id', $codigo->id)->first())->except('id')->all();

    expect(fn () => DB::table('codigos_barras')->insert([...$fila, 'codigo' => '0'.ean('770200102352'), 'producto_id' => $this->panales->id]))->toThrow(QueryException::class, 'codigos_barras_un_destino')
        ->and(fn () => DB::table('codigos_barras')->insert([...$fila, 'codigo' => '0'.ean('770200102352'), 'catalogo_maestro_id' => null]))->toThrow(QueryException::class, 'codigos_barras_un_destino')
        ->and(fn () => DB::table('codigos_barras')->insert($fila))->toThrow(QueryException::class, 'codigos_barras_uno_por_drogueria');
});

// --- Quitar un código mal asociado ---------------------------------------------

it('el regente o el administrador quitan un código; queda en la bitácora y la próxima vez se pregunta de nuevo', function () {
    $administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $administrador->assignRole(RolBase::Administrador->value);
    $uno = ($this->asociar)(ean('770200102351'), $this->losartan);
    $dos = ($this->asociar)(ean('770700000001'), $this->panales);

    app(QuitarCodigoDeBarras::class)->handle($uno->id, $this->regente->id);
    app(QuitarCodigoDeBarras::class)->handle($dos->id, $administrador->id);
    // Quitar uno que otro ya quitó no es un error.
    app(QuitarCodigoDeBarras::class)->handle($dos->id, $administrador->id);

    expect(CodigoBarras::count())->toBe(0)
        ->and($this->codigos->buscar(ean('770200102351'))->estado)->toBe(EstadoDeCodigo::Desconocido)
        ->and(RegistroAuditoria::query()->where('accion', 'codigo_barras.quitado')->orderBy('id')->first()->antes_json)->toEqual([
            'codigo' => '0'.ean('770200102351'), 'catalogo_maestro_id' => $this->losartan->catalogo_maestro_id, 'producto_id' => null, 'asociado_por' => $this->vendedor->id,
        ]);
});

it('el vendedor no quita códigos', function () {
    $uno = ($this->asociar)(ean('770200102351'), $this->losartan);

    expect(fn () => app(QuitarCodigoDeBarras::class)->handle($uno->id, $this->vendedor->id))->toThrow(AuthorizationException::class);
    expect(CodigoBarras::count())->toBe(1);
});

it('desde la pantalla: el regente ve quién asoció cada código y lo quita confirmando', function () {
    ($this->asociar)(ean('770200102351'), $this->losartan);
    $codigo = CodigoBarras::sole();

    Livewire::actingAs($this->regente)->test(ListaCodigosDeBarras::class)
        ->assertSee(ean('770200102351'))->assertSee('LOSARTAN 50 MG')->assertSee('Marta Rojas')
        ->call('pedirConfirmacion', $codigo->id)
        ->assertSee('¿Quitar el código')
        ->call('quitar')
        ->assertDispatched('codigo-resuelto')
        ->assertSee('Código quitado');

    expect(CodigoBarras::count())->toBe(0);
});

it('la pantalla la ven el regente y el administrador; el vendedor recibe 403', function () {
    $administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $administrador->assignRole(RolBase::Administrador->value);
    $administrador->forceFill(['two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();

    $this->actingAs($this->regente)->get('/panel/productos/codigos')->assertOk();
    $this->actingAs($administrador)->get('/panel/productos/codigos')->assertOk();
    $this->actingAs($this->vendedor)->get('/panel/productos/codigos')->assertForbidden();
});
