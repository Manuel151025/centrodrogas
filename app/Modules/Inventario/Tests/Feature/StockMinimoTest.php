<?php

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\FijarStockMinimo;
use App\Modules\Inventario\Consultas\BajoMinimo;
use App\Modules\Inventario\Data\ProductoBajoMinimo;
use App\Modules\Inventario\Exceptions\MinimoRechazado;
use App\Modules\Inventario\Livewire\BajoMinimo as PantallaBajoMinimo;
use App\Modules\Inventario\Livewire\LotesDelProducto;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\Lote;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * Stock mínimo (HU-04.8, RF04-09). Alerta cuando lo vendible llega al mínimo
 * o baja de él (decisión del propietario: es el punto de pedido). Lo fijan el
 * administrador y el regente. Hoy es 18/11/2026.
 */

beforeEach(function () {
    $this->travelTo(new DateTimeImmutable('2026-11-18 10:00'));
    $this->hoy = new DateTimeImmutable('2026-11-18 10:00');

    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);
    $this->administrador->forceFill(['two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();

    $this->regente = User::factory()->deDrogueria($this->drogueria)->create();
    PersonalSanitario::factory()->for($this->regente, 'usuario')->create();
    $this->regente->assignRole(RolBase::DirectorTecnico->value);

    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create();
    $this->vendedor->assignRole(RolBase::Vendedor->value);

    $this->panales = Producto::factory()->create(['nombre' => 'Pañales etapa 3']);
    $this->toallas = Producto::factory()->create(['nombre' => 'Toallas húmedas']);

    $this->lote = fn (Producto $producto, int $unidades, string $vence = '2027-06-30') => Lote::factory()
        ->deProducto($producto->id, $this->drogueria->id)->conUnidades($unidades)->venceEl($vence)->create();
    $this->fijar = fn (Producto $producto, ?int $minimo, ?User $quien = null, ?int $version = null) => app(FijarStockMinimo::class)
        ->handle($producto->id, $minimo, $version ?? (Existencia::query()->where('producto_id', $producto->id)->value('version') ?? 0), ($quien ?? $this->administrador)->id);
    $this->bajoMinimo = fn (): array => array_map(fn (ProductoBajoMinimo $p) => [$p->nombre, $p->vendibles, $p->minimo], app(BajoMinimo::class)->listar($this->hoy));
});

it('con un mínimo de 10, alerta con 10 o menos vendibles; con 11 no', function (int $unidades, bool $alerta) {
    ($this->lote)($this->panales, $unidades);
    ($this->fijar)($this->panales, 10);

    expect(($this->bajoMinimo)())->toBe($alerta ? [['Pañales etapa 3', $unidades, 10]] : []);
})->with([
    '8 vendibles' => [8, true],
    '10 vendibles, justo el mínimo' => [10, true],
    '11 vendibles' => [11, false],
]);

it('cuenta lo vendible: lo vencido, lo que salió de la venta y lo bloqueado no cuentan', function () {
    ($this->lote)($this->panales, 8);
    ($this->lote)($this->panales, 50, '2026-11-18');   // vence hoy: ya salió de la venta
    Lote::factory()->deProducto($this->panales->id, $this->drogueria->id)->conUnidades(50)->venceEl('2027-06-30')->bloqueado()->create();
    ($this->fijar)($this->panales, 10);

    expect(($this->bajoMinimo)())->toBe([['Pañales etapa 3', 8, 10]]);
});

it('un medicamento que vence en menos de 30 días ya no cuenta como vendible', function () {
    $medicamento = Producto::factory()->medicamento()->create();
    ($this->lote)($medicamento, 4, '2027-06-30');
    ($this->lote)($medicamento, 40, '2026-12-08');   // vence en 20 días
    ($this->fijar)($medicamento, 10);

    expect(array_column(($this->bajoMinimo)(), 1))->toBe([4]);
});

it('la lista no ve los mínimos de otra droguería', function () {
    $otra = Drogueria::factory()->create();
    $ajeno = Producto::factory()->deDrogueria($otra)->create();
    (new Existencia)->forceFill(['drogueria_id' => $otra->id, 'producto_id' => $ajeno->id, 'stock_minimo' => 5])->save();

    expect(app(BajoMinimo::class)->listar($this->hoy))->toBe([]);
});

it('un producto sin mínimo no alerta, aunque no tenga unidades; uno con mínimo y sin lotes sí', function () {
    ($this->fijar)($this->toallas, 5);

    expect(($this->bajoMinimo)())->toBe([['Toallas húmedas', 0, 5]]);
});

it('quitar el mínimo deja de alertar', function () {
    ($this->fijar)($this->panales, 10);
    ($this->fijar)($this->panales, null);

    expect(($this->bajoMinimo)())->toBe([])->and(Existencia::query()->sole()->stock_minimo)->toBeNull();
});

it('primero el que está más lejos de su mínimo', function () {
    // 1 de 4 (25 %) antes que 50 de 100 (50 %), aunque a este le falten más unidades (50 contra 3).
    ($this->lote)($this->panales, 50);
    ($this->lote)($this->toallas, 1);
    ($this->fijar)($this->panales, 100);
    ($this->fijar)($this->toallas, 4);

    expect(array_column(($this->bajoMinimo)(), 0))->toBe(['Toallas húmedas', 'Pañales etapa 3']);
});

it('un producto borrado del catálogo ya no alerta', function () {
    ($this->fijar)($this->panales, 10);
    $this->panales->delete();

    expect(($this->bajoMinimo)())->toBe([]);
});

it('lo fijan el administrador y el regente; el vendedor no', function () {
    expect(($this->fijar)($this->panales, 10, $this->regente)->stock_minimo)->toBe(10)
        ->and(($this->fijar)($this->panales, 12, $this->administrador)->stock_minimo)->toBe(12)
        ->and(fn () => ($this->fijar)($this->panales, 3, $this->vendedor))->toThrow(AuthorizationException::class);
    expect(Existencia::query()->sole()->stock_minimo)->toBe(12);
});

it('el mínimo es un entero entre 1 y 100.000', function (int $minimo) {
    expect(fn () => ($this->fijar)($this->panales, $minimo))->toThrow(MinimoRechazado::class, 'entre 1 y 100.000');
    expect(Existencia::count())->toBe(0);
})->with([0, -3, 100_001]);

it('la base tampoco admite un mínimo de cero', function () {
    ($this->fijar)($this->panales, 10);

    expect(fn () => DB::table('existencias')->update(['stock_minimo' => 0]))->toThrow(QueryException::class);
});

it('si otra persona cambió el mínimo mientras se editaba, se rechaza', function () {
    ($this->fijar)($this->panales, 10);   // versión 1

    expect(fn () => ($this->fijar)($this->panales, 20, version: 0))->toThrow(MinimoRechazado::class, 'Otra persona cambió el mínimo');
    expect(Existencia::query()->sole()->stock_minimo)->toBe(10);

    // Quien abrió antes de que existiera la fila también choca.
    expect(fn () => ($this->fijar)($this->toallas, 5, version: 3))->toThrow(MinimoRechazado::class, 'Otra persona');
});

it('deja en la bitácora el mínimo de antes y el de después; sin cambio no escribe nada', function () {
    ($this->fijar)($this->panales, 10);
    ($this->fijar)($this->panales, 15);
    ($this->fijar)($this->panales, 15);
    ($this->fijar)($this->toallas, null);   // no tenía: nada que quitar

    $registros = RegistroAuditoria::query()->where('accion', 'existencia.minimo_cambiado')->orderBy('id')->get();
    expect($registros->map(fn ($r) => [(int) $r->modelo_id, $r->antes_json['stock_minimo'], $r->despues_json['stock_minimo']])->all())
        ->toBe([[$this->panales->id, null, 10], [$this->panales->id, 10, 15]])
        ->and(Existencia::query()->where('producto_id', $this->panales->id)->value('version'))->toBe(2)
        ->and(Existencia::query()->where('producto_id', $this->toallas->id)->value('version') ?? 0)->toBe(0)
        ->and(($this->bajoMinimo)())->toBe([['Pañales etapa 3', 0, 15]]);
});

it('un producto de otra droguería no tiene mínimo aquí', function () {
    $ajeno = Producto::factory()->deDrogueria(Drogueria::factory()->create())->create();

    expect(fn () => app(FijarStockMinimo::class)->handle($ajeno->id, 5, 0, $this->administrador->id))->toThrow(ModelNotFoundException::class);
    expect(Existencia::count())->toBe(0);
});

// --- Las pantallas -----------------------------------------------------------------

it('desde la página del producto: fija el mínimo (con punto de mil), ve el aviso y lo puede quitar', function () {
    ($this->lote)($this->panales, 900);

    $pantalla = Livewire::actingAs($this->regente)->test(LotesDelProducto::class, ['producto' => $this->panales->id])
        ->assertSee('Sin mínimo: no alerta.')
        ->set('minimo', '1.000')
        ->call('guardarMinimo')
        ->assertHasNoErrors()
        ->assertSee('Mínimo guardado: 1000 unidades.')
        ->assertSee('hay que pedir');
    expect(Existencia::query()->sole()->stock_minimo)->toBe(1000);

    $pantalla->set('minimo', '')->call('guardarMinimo')->assertHasNoErrors()->assertSee('quedó sin mínimo');
    expect(Existencia::query()->sole()->stock_minimo)->toBeNull();
});

it('desde la página del producto: si otra persona lo cambió, se ve el error y lo escrito no se pierde', function () {
    $pantalla = Livewire::actingAs($this->administrador)->test(LotesDelProducto::class, ['producto' => $this->panales->id]);
    ($this->fijar)($this->panales, 7, $this->regente);

    $pantalla->set('minimo', '12')->call('guardarMinimo')->assertHasErrors(['minimo'])->assertSet('minimo', '12');
    expect(Existencia::query()->sole()->stock_minimo)->toBe(7);

    // Con la versión nueva ya cargada, guardar otra vez funciona.
    $pantalla->call('guardarMinimo')->assertHasNoErrors();
    expect(Existencia::query()->sole()->stock_minimo)->toBe(12);
});

it('desde la página del producto: un valor mal escrito no carga la versión nueva; el siguiente intento ve el choque', function () {
    ($this->fijar)($this->panales, 10, $this->regente);
    $pantalla = Livewire::actingAs($this->administrador)->test(LotesDelProducto::class, ['producto' => $this->panales->id]);
    ($this->fijar)($this->panales, 50, $this->regente);   // el regente lo cambia mientras tanto

    $pantalla->set('minimo', '0')->call('guardarMinimo')->assertHasErrors(['minimo']);
    $pantalla->set('minimo', '5')->call('guardarMinimo')->assertHasErrors(['minimo']);

    expect(Existencia::query()->sole()->stock_minimo)->toBe(50);
});

it('desde la página del producto: texto que no es un número no se guarda', function () {
    Livewire::actingAs($this->administrador)->test(LotesDelProducto::class, ['producto' => $this->panales->id])
        ->set('minimo', '12 cajas')->call('guardarMinimo')->assertHasErrors(['minimo']);
    expect(Existencia::count())->toBe(0);
});

it('desde la página del producto: el vendedor ve el mínimo pero no el formulario; si lo fuerza, ve el error', function () {
    ($this->fijar)($this->panales, 10);

    Livewire::actingAs($this->vendedor)->test(LotesDelProducto::class, ['producto' => $this->panales->id])
        ->assertSee('Mínimo:')
        ->assertDontSeeHtml('wire:submit="guardarMinimo"')
        ->set('minimo', '3')->call('guardarMinimo')->assertHasErrors(['minimo']);
    expect(Existencia::query()->sole()->stock_minimo)->toBe(10);
});

it('la lista bajo el mínimo y la tarjeta del tablero', function () {
    ($this->lote)($this->panales, 3);
    ($this->fijar)($this->panales, 10);
    ($this->fijar)($this->toallas, 2);

    Livewire::actingAs($this->vendedor)->test(PantallaBajoMinimo::class)
        ->assertSeeInOrder(['Toallas húmedas', 'Ninguna', '2', 'Pañales etapa 3', '3', '10']);

    $this->actingAs($this->administrador)->get(route('panel.inicio'))->assertOk()
        ->assertSee('2 productos están en su mínimo o por debajo')
        ->assertSee('Toallas húmedas: ninguna vendible, mínimo 2.');
});

it('el domiciliario no ve la lista', function () {
    $domiciliario = User::factory()->deDrogueria($this->drogueria)->create();
    $domiciliario->assignRole(RolBase::Domiciliario->value);

    $this->actingAs($domiciliario)->get(route('panel.inventario.bajo-minimo'))->assertForbidden();
});
