<?php

use App\Modules\Catalogo\Actions\ActivarProductoDesdeMaestro;
use App\Modules\Catalogo\Actions\RetirarProducto;
use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Exceptions\RetiroRechazado;
use App\Modules\Catalogo\Livewire\FichaProducto;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\AjustarLote;
use App\Modules\Inventario\Actions\DarDeBajaPorVencimiento;
use App\Modules\Inventario\Actions\DescontarPorFefo;
use App\Modules\Inventario\Consultas\Vencimientos;
use App\Modules\Inventario\Contracts\ConsultaInventario;
use App\Modules\Inventario\Data\LoteEnRiesgo;
use App\Modules\Inventario\Exceptions\BajaRechazada;
use App\Modules\Inventario\Exceptions\StockInsuficiente;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * Retirar un producto del catálogo (HU-04.9; doc 03 §6.5 pendiente 17). No se
 * retira mientras tenga unidades que se puedan vender (decisión del
 * propietario). Hoy es 18/11/2026.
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

    $this->panales = Producto::factory()->create(['nombre' => 'Pañales etapa 3', 'publicado' => true, 'destacable' => true]);

    $this->lote = fn (Producto $producto, int $unidades, string $vence, string $numero = 'L-1') => Lote::factory()
        ->deProducto($producto->id, $this->drogueria->id)->conUnidades($unidades)->venceEl($vence)->create(['numero_lote' => $numero]);
    $this->retirar = fn (Producto $producto, ?User $quien = null, ?int $version = null) => app(RetirarProducto::class)
        ->handle($producto->id, $version ?? Producto::withTrashed()->find($producto->id)->version, ($quien ?? $this->administrador)->id, $this->hoy);
    $this->fuera = fn (): array => array_map(fn (LoteEnRiesgo $l) => [$l->lote->numero_lote, $l->retirado], app(Vencimientos::class)->fueraDeLaVenta($this->hoy));
});

it('un producto sin unidades se retira: sale del catálogo, se despublica y queda en la bitácora', function () {
    ($this->retirar)($this->panales);

    $retirado = Producto::withTrashed()->findOrFail($this->panales->id);
    expect($retirado->trashed())->toBeTrue()
        ->and([$retirado->publicado, $retirado->destacable])->toBe([false, false])
        ->and(app(ConsultaCatalogo::class)->producto($this->panales->id))->toBeNull()
        ->and(RegistroAuditoria::query()->where('accion', 'producto.retirado')->sole()->antes_json)->toEqual(['publicado' => true, 'destacable' => true]);
});

it('con unidades que se pueden vender no se retira', function () {
    ($this->lote)($this->panales, 7, '2027-06-30');

    expect(fn () => ($this->retirar)($this->panales))->toThrow(RetiroRechazado::class, 'Todavía tiene 7 unidades que se pueden vender');
    expect(Producto::query()->find($this->panales->id))->not->toBeNull();
});

it('lo que salió de la venta no impide retirarlo, y queda en «fuera de la venta» para la baja', function () {
    ($this->lote)($this->panales, 4, '2026-11-18', 'VENCE-HOY');   // ya salió de la venta

    ($this->retirar)($this->panales);

    expect(($this->fuera)())->toBe([['VENCE-HOY', true]]);
});

it('con unidades en lotes bloqueados no se retira: una vez retirado, nada las alcanzaría', function () {
    Lote::factory()->deProducto($this->panales->id, $this->drogueria->id)->conUnidades(3)->venceEl('2027-06-30')->bloqueado()->create();

    expect(fn () => ($this->retirar)($this->panales))->toThrow(RetiroRechazado::class, 'Tiene 3 unidades en lotes bloqueados');
    expect(Producto::query()->find($this->panales->id))->not->toBeNull();
});

it('un medicamento de control especial retirado no se da de baja con el acta común: ni se puede marcar', function () {
    $controlado = Producto::factory()->medicamento(CondicionVenta::ControlEspecial)->create();
    $lote = ($this->lote)($controlado, 2, '2026-12-01', 'CE-RET');   // ya fuera de la venta
    ($this->retirar)($controlado);

    $fuera = app(Vencimientos::class)->fueraDeLaVenta($this->hoy)[0];
    expect($fuera->esControlEspecial)->toBeTrue()
        // Su nombre es el del maestro, aunque esté retirado: el regente tiene que saber qué caja es.
        ->and($fuera->productoNombre)->toBe(CatalogoMaestro::query()->findOrFail($controlado->catalogo_maestro_id)->nombre_comercial)
        ->and(fn () => app(DarDeBajaPorVencimiento::class)->handle([$lote->id => $lote->fresh()->version], 'Ecoresiduos', 'CDF-1', '2026-11-18', 'B-CE', $this->regente->id, $this->hoy))
        ->toThrow(BajaRechazada::class, 'control especial');
    expect($lote->fresh()->cantidad_actual)->toBe(2);
});

it('la baja de lo de un retirado no puede decir que se entregó antes de recibirlo o de retirarlo', function () {
    $this->travelTo(new DateTimeImmutable('2026-11-10 10:00'));
    ($this->retirar)($this->panales);
    $this->travelTo(new DateTimeImmutable('2026-11-18 10:00'));
    $lote = ($this->lote)($this->panales, 6, '2027-01-10', 'TARDE');   // fecha de ingreso: 18/11/2026

    $baja = fn (string $dia) => app(DarDeBajaPorVencimiento::class)->handle([$lote->id => $lote->fresh()->version], 'Ecoresiduos', 'CDF-1', $dia, 'B-'.$dia, $this->regente->id, $this->hoy);

    expect(fn () => $baja('2026-11-17'))->toThrow(BajaRechazada::class, 'Revise el día de la entrega');
    expect($baja('2026-11-18')->entregado_el->format('Y-m-d'))->toBe('2026-11-18');
});

it('lo de un no farmacéutico retirado conserva su regla de vida útil para decir cuándo salió de la venta', function () {
    ($this->retirar)($this->panales);
    // Llegó en el mismo instante en que se retiraba. No farmacéutico: se vendería hasta el 30/11.
    ($this->lote)($this->panales, 5, '2026-12-01', 'P-DIC');

    $lote = app(Vencimientos::class)->fueraDeLaVenta($this->hoy)[0];
    expect([$lote->lote->numero_lote, $lote->retirado, $lote->ultimoDiaDeVenta->format('Y-m-d')])->toBe(['P-DIC', true, '2026-11-30']);

    Livewire::actingAs($this->regente)->test(App\Modules\Inventario\Livewire\Vencimientos::class)->assertSee('18/11/2026, al retirarlo');
});

it('si le quedan lotes con fecha (una recepción en el mismo instante), no se venden y van a «fuera de la venta», no a las alertas', function () {
    ($this->retirar)($this->panales);
    // Una recepción que entró en el mismo instante: el lote existe aunque el producto ya no.
    ($this->lote)($this->panales, 6, '2027-01-10', 'TARDE');

    expect(app(ConsultaInventario::class)->disponibles([$this->panales->id], $this->hoy))->toBe([$this->panales->id => 0])
        ->and(fn () => app(DescontarPorFefo::class)->handle([$this->panales->id => 1], $this->hoy, $this->vendedor->id, 'venta_mostrador', 'V-1'))->toThrow(StockInsuficiente::class)
        ->and(($this->fuera)())->toBe([['TARDE', true]])
        ->and(app(Vencimientos::class)->porSalirDeLaVenta($this->hoy))->toBe([]);
});

it('el regente da de baja lo que quedó de un producto retirado, aunque su lote no esté vencido', function () {
    ($this->retirar)($this->panales);
    $lote = ($this->lote)($this->panales, 6, '2027-01-10', 'TARDE');

    $acta = app(DarDeBajaPorVencimiento::class)->handle([$lote->id => $lote->fresh()->version], 'Ecoresiduos del Sur', 'CDF-7', '2026-11-18', 'B-1', $this->regente->id, $this->hoy);

    $movimiento = MovimientoInventario::query()->where('lote_id', $lote->id)->sole();
    expect($lote->fresh()->cantidad_actual)->toBe(0)
        ->and($movimiento->motivo)->toBe("Baja de un producto retirado del catálogo, acta {$acta->id}")
        ->and($acta->items()->sole()->producto_nombre)->toBe('Pañales etapa 3 (retirado del catálogo)');
});

it('su historia queda intacta: movimientos y bitácora', function () {
    $lote = ($this->lote)($this->panales, 2, '2027-06-30');
    app(AjustarLote::class)->handle($lote->id, -2, 'Se rompieron', 'AJ-1', $this->administrador->id);
    $antes = [MovimientoInventario::count(), RegistroAuditoria::count()];

    ($this->retirar)($this->panales);

    expect(MovimientoInventario::count())->toBe($antes[0])
        ->and(RegistroAuditoria::count())->toBe($antes[1] + 1)
        ->and(MovimientoInventario::query()->where('producto_id', $this->panales->id)->count())->toBe(1);
});

it('lo retira el administrador; el regente y el vendedor no', function (string $quien) {
    expect(fn () => ($this->retirar)($this->panales, $this->{$quien}))->toThrow(AuthorizationException::class);
    expect(Producto::query()->find($this->panales->id))->not->toBeNull();
})->with(['regente', 'vendedor']);

it('si otra persona cambió el producto mientras tanto, no se retira', function () {
    expect(fn () => ($this->retirar)($this->panales, version: 99))->toThrow(RetiroRechazado::class, 'Otra persona cambió este producto');
    expect(Producto::query()->find($this->panales->id))->not->toBeNull();
});

it('un medicamento retirado se puede volver a activar desde el maestro, y vuelve sin publicar', function () {
    $maestro = CatalogoMaestro::factory()->condicion(CondicionVenta::VentaLibre)->create();
    $producto = app(ActivarProductoDesdeMaestro::class)->handle($maestro->id, '12000', $this->administrador->id);
    $producto->forceFill(['publicado' => true])->save();

    ($this->retirar)($producto);
    $vuelve = app(ActivarProductoDesdeMaestro::class)->handle($maestro->id, '13000', $this->administrador->id);

    expect($vuelve->id)->toBe($producto->id)->and($vuelve->trashed())->toBeFalse()->and($vuelve->publicado)->toBeFalse();
});

// --- La pantalla -------------------------------------------------------------------

it('desde la ficha: se retira y vuelve a la lista con el aviso', function () {
    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id])
        ->assertSee('Retirar del catálogo')
        ->call('retirar')
        ->assertHasNoErrors()
        ->assertRedirect(route('panel.productos.lista'));

    expect(Producto::query()->find($this->panales->id))->toBeNull();
    $this->actingAs($this->administrador)->get(route('panel.productos.lista'))->assertSee('se retiró del catálogo');
});

it('desde la ficha: con unidades vendibles se ve por qué no se retira', function () {
    ($this->lote)($this->panales, 1, '2027-06-30');

    Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id])
        ->call('retirar')
        ->assertHasErrors(['retiro'])
        ->assertSee('Todavía tiene 1 unidad que se puede vender')
        ->assertNoRedirect();
});

it('desde la ficha: el vendedor no ve cómo retirarlo, y si lo fuerza ve el error', function () {
    Livewire::actingAs($this->vendedor)->test(FichaProducto::class, ['producto' => $this->panales->id])
        ->assertDontSeeHtml('wire:click="retirar"')
        ->call('retirar')
        ->assertHasErrors(['retiro']);

    expect(Producto::query()->find($this->panales->id))->not->toBeNull();
});

it('desde la ficha: si otra persona cambió el producto, se carga lo actual y el siguiente intento funciona', function () {
    $pantalla = Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id]);
    $this->panales->forceFill(['version' => $this->panales->fresh()->version + 1])->save();

    $pantalla->call('retirar')->assertHasErrors(['retiro'])->assertSee('Otra persona cambió este producto');
    expect(Producto::query()->find($this->panales->id))->not->toBeNull();

    $pantalla->call('retirar')->assertRedirect(route('panel.productos.lista'));
    expect(Producto::query()->find($this->panales->id))->toBeNull();
});

it('desde la ficha: si ya lo retiró otra pestaña, vuelve a la lista sin error', function () {
    $pantalla = Livewire::actingAs($this->administrador)->test(FichaProducto::class, ['producto' => $this->panales->id]);
    ($this->retirar)($this->panales);

    $pantalla->call('retirar')->assertHasNoErrors()->assertRedirect(route('panel.productos.lista'));
});

it('la ficha de un producto retirado ya no se abre', function () {
    ($this->retirar)($this->panales);

    $this->actingAs($this->administrador)->get(route('panel.productos.ficha', $this->panales->id))->assertNotFound();
});
