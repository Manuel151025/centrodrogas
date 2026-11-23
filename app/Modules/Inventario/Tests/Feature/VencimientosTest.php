<?php

use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Contracts\ConsultaPersonalSanitario;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\AjustarLote;
use App\Modules\Inventario\Actions\DarDeBajaPorVencimiento;
use App\Modules\Inventario\Actions\DescontarPorFefo;
use App\Modules\Inventario\Consultas\Vencimientos;
use App\Modules\Inventario\Data\LoteEnRiesgo;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Exceptions\ActaInmutable;
use App\Modules\Inventario\Exceptions\BajaRechazada;
use App\Modules\Inventario\Exceptions\StockInsuficiente;
use App\Modules\Inventario\Livewire\AlertaVencimientos;
use App\Modules\Inventario\Livewire\Vencimientos as PantallaVencimientos;
use App\Modules\Inventario\Models\ActaBaja;
use App\Modules\Inventario\Models\ActaBajaItem;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Modules\Shared\Enums\TipoMovimiento;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * Vencimientos: alertas desde el corte de vida útil, lo que ya salió de la
 * venta y su baja con acta (HU-04.7, RF04-07, RF04-08).
 *
 * Hoy es 18/11/2026. Un medicamento se vende hasta 30 días antes de vencer;
 * lo demás, hasta 1 día antes.
 */

beforeEach(function () {
    $this->travelTo(new DateTimeImmutable('2026-11-18 10:00'));
    $this->hoy = new DateTimeImmutable('2026-11-18 10:00');

    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->regente = User::factory()->deDrogueria($this->drogueria)->create();
    $this->registro = PersonalSanitario::factory()->for($this->regente, 'usuario')->create(['numero_registro' => 'RF-445566']);
    $this->regente->assignRole(RolBase::DirectorTecnico->value);
    $this->regente->forceFill(['two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();

    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);

    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create();
    $this->vendedor->assignRole(RolBase::Vendedor->value);

    $this->medicamento = Producto::factory()->medicamento()->create();
    // El nombre de un medicamento es el del maestro del INVIMA.
    $this->nombreMedicamento = app(ConsultaCatalogo::class)->producto($this->medicamento->id)->nombre;
    $this->panales = Producto::factory()->create(['nombre' => 'Pañales etapa 3']);

    $this->lote = fn (Producto $producto, string $vence, int $unidades = 10, string $costo = '1500.00', string $numero = 'L-1') => Lote::factory()
        ->deProducto($producto->id, $this->drogueria->id)->conUnidades($unidades)->venceEl($vence)
        // Recibido antes de la prueba: la baja exige entregarlo después de su ingreso (la fábrica pone el día real).
        ->create(['numero_lote' => $numero, 'costo_unitario' => $costo, 'fecha_ingreso' => '2026-09-01']);

    $this->claves = 0;
    $this->darDeBaja = fn (array $lotes, ?User $quien = null, string $gestor = 'Ecoresiduos del Sur S.A.S.', string $certificado = 'CDF-2026-118', string $entregadoEl = '2026-11-18', ?string $clave = null) => app(DarDeBajaPorVencimiento::class)
        // Por defecto, cada lote tal como está ahora (la versión que se vio).
        ->handle(collect($lotes)->mapWithKeys(fn (Lote $l): array => [$l->id => $l->fresh()?->version ?? $l->version])->all(), $gestor, $certificado, $entregadoEl, $clave ?? 'BAJA-'.(++$this->claves), ($quien ?? $this->regente)->id, $this->hoy);

    $this->resumen = fn (array $lotes): array => array_map(fn (LoteEnRiesgo $l): array => [$l->lote->numero_lote, $l->diasParaSalir, $l->tramo()], $lotes);
});

// --- Alertas -----------------------------------------------------------------------

it('las alertas de 30, 60 y 90 días se cuentan desde el último día de venta, no desde el vencimiento', function () {
    ($this->lote)($this->medicamento, '2027-01-17', numero: 'M-30');   // último día de venta: 18/12/2026, en 30 días
    ($this->lote)($this->medicamento, '2027-01-18', numero: 'M-31');   // en 31 días
    ($this->lote)($this->medicamento, '2027-02-16', numero: 'M-60');   // en 60 días
    ($this->lote)($this->medicamento, '2027-03-18', numero: 'M-90');   // en 90 días
    ($this->lote)($this->medicamento, '2027-03-19', numero: 'M-91');   // en 91 días: todavía no
    ($this->lote)($this->panales, '2026-12-19', numero: 'P-30');       // no farmacéutico: 1 día antes, en 30 días
    ($this->lote)($this->panales, '2027-02-18', numero: 'P-91');       // no farmacéutico, en 91 días: todavía no

    $alertas = collect(($this->resumen)(app(Vencimientos::class)->porSalirDeLaVenta($this->hoy)))->sortBy(0)->values()->all();

    expect($alertas)->toBe([
        ['M-30', 30, 30],
        ['M-31', 31, 60],
        ['M-60', 60, 60],
        ['M-90', 90, 90],
        ['P-30', 30, 30],
    ]);
});

it('el último día de venta todavía está en las alertas; el día siguiente el lote ya está fuera de la venta', function () {
    ($this->lote)($this->medicamento, '2026-12-18', numero: 'HOY');   // último día de venta: hoy
    ($this->lote)($this->medicamento, '2026-12-17', numero: 'AYER');  // salió ayer
    ($this->lote)($this->panales, '2026-11-18', numero: 'P-VENCE');   // no farmacéutico que vence hoy: salió ayer

    $consulta = app(Vencimientos::class);

    expect(($this->resumen)($consulta->porSalirDeLaVenta($this->hoy)))->toBe([['HOY', 0, 30]])
        ->and(collect($consulta->fueraDeLaVenta($this->hoy))->map(fn (LoteEnRiesgo $l) => [$l->lote->numero_lote, $l->diasParaSalir])->sortBy(0)->values()->all())
        ->toBe([['AYER', -1], ['P-VENCE', -1]]);
});

it('fuera de la venta: con su valor a costo, el de más valor primero; sin los bloqueados ni los agotados', function () {
    ($this->lote)($this->medicamento, '2026-12-01', 10, '1500.00', 'BARATO');
    ($this->lote)($this->medicamento, '2026-12-10', 4, '12500.50', 'CARO');
    ($this->lote)($this->medicamento, '2026-12-01', 0, numero: 'AGOTADO');
    Lote::factory()->deProducto($this->medicamento->id, $this->drogueria->id)->conUnidades(5)->venceEl('2026-12-01')->bloqueado()->create(['numero_lote' => 'BLOQUEADO']);

    $fuera = app(Vencimientos::class)->fueraDeLaVenta($this->hoy);

    expect(array_map(fn (LoteEnRiesgo $l) => [$l->lote->numero_lote, $l->valor->paraLeer()], $fuera))->toBe([
        ['CARO', '$ 50.002'],
        ['BARATO', '$ 15.000'],
    ]);
});

it('en las alertas también va primero el de más valor', function () {
    ($this->lote)($this->medicamento, '2027-01-10', 2, '1000.00', 'POCO');
    ($this->lote)($this->medicamento, '2027-01-15', 20, '1000.00', 'MUCHO');

    expect(array_map(fn (LoteEnRiesgo $l) => $l->lote->numero_lote, app(Vencimientos::class)->porSalirDeLaVenta($this->hoy)))->toBe(['MUCHO', 'POCO']);
});

// --- La baja -----------------------------------------------------------------------

it('la baja deja el acta con copia de lo que era, un movimiento por lote con el acta como documento, y el lote en 0 y vencido', function () {
    $uno = ($this->lote)($this->medicamento, '2026-12-01', 10, '1500.00', 'V-1');
    $dos = ($this->lote)($this->panales, '2026-11-10', 3, '9900.00', 'V-2');

    $acta = ($this->darDeBaja)([$uno, $dos]);

    expect([$acta->gestor, $acta->certificado_gestor, $acta->entregado_el->format('Y-m-d'), $acta->firmado_por, $acta->registro_firmante])
        ->toBe(['Ecoresiduos del Sur S.A.S.', 'CDF-2026-118', '2026-11-18', $this->regente->id, 'RF-445566'])
        ->and($acta->items()->orderBy('lote_id')->get()->map(fn ($i) => [$i->producto_nombre, $i->numero_lote, $i->fecha_vencimiento->format('Y-m-d'), $i->cantidad, $i->costo_unitario])->all())
        ->toBe([
            [$this->nombreMedicamento, 'V-1', '2026-12-01', 10, '1500.00'],
            ['Pañales etapa 3', 'V-2', '2026-11-10', 3, '9900.00'],
        ]);

    $movimientos = MovimientoInventario::query()->orderBy('lote_id')->get();
    expect($movimientos->map(fn ($m) => [$m->lote_id, $m->tipo, $m->cantidad, $m->saldo_anterior, $m->saldo_nuevo, $m->documento_tipo, $m->documento_id])->all())->toBe([
        [$uno->id, TipoMovimiento::BajaVencimiento, 10, 10, 0, 'acta_baja', (string) $acta->id],
        [$dos->id, TipoMovimiento::BajaVencimiento, 3, 3, 0, 'acta_baja', (string) $acta->id],
    ])
        ->and([$uno->fresh()->cantidad_actual, $uno->fresh()->estado, $dos->fresh()->estado])->toBe([0, EstadoLote::Vencido, EstadoLote::Vencido])
        ->and(app(Vencimientos::class)->fueraDeLaVenta($this->hoy))->toBe([]);

    $registro = RegistroAuditoria::query()->where('accion', 'acta_baja.registrada')->sole();
    expect([$registro->modelo, (int) $registro->modelo_id, $registro->user_id])->toBe(['acta_baja', $acta->id, $this->regente->id])
        ->and($registro->despues_json['unidades'])->toBe(13);
});

it('lo que todavía se vende no se da de baja', function () {
    $todavia = ($this->lote)($this->medicamento, '2026-12-18', numero: 'ULTIMO-DIA');

    expect(fn () => ($this->darDeBaja)([$todavia]))->toThrow(BajaRechazada::class, 'ULTIMO-DIA todavía se puede vender');
    expect($todavia->fresh()->cantidad_actual)->toBe(10)->and(ActaBaja::count())->toBe(0);
});

it('un lote bloqueado o sin unidades no se da de baja por vencimiento, y si uno falla no se da de baja ninguno', function () {
    $bueno = ($this->lote)($this->medicamento, '2026-12-01', numero: 'BUENO');
    $bloqueado = Lote::factory()->deProducto($this->medicamento->id, $this->drogueria->id)->conUnidades(5)->venceEl('2026-12-01')->bloqueado()->create(['numero_lote' => 'BLOQ']);
    $vacio = ($this->lote)($this->medicamento, '2026-12-01', 0, numero: 'VACIO');

    expect(fn () => ($this->darDeBaja)([$bueno, $bloqueado]))->toThrow(BajaRechazada::class, 'BLOQ está Bloqueado')
        ->and(fn () => ($this->darDeBaja)([$bueno, $vacio]))->toThrow(BajaRechazada::class, 'VACIO ya no tiene unidades');
    expect($bueno->fresh()->cantidad_actual)->toBe(10)->and(ActaBaja::count())->toBe(0)->and(MovimientoInventario::count())->toBe(0);
});

it('lo de control especial no se da de baja aquí: tiene su trámite (M16)', function () {
    $controlado = Producto::factory()->medicamento(CondicionVenta::ControlEspecial)->create();
    $lote = ($this->lote)($controlado, '2026-12-01', numero: 'CE-1');

    expect(fn () => ($this->darDeBaja)([$lote]))->toThrow(BajaRechazada::class, 'control especial');
});

it('solo el regente da de baja, y con el registro vigente', function () {
    $lote = ($this->lote)($this->medicamento, '2026-12-01');

    expect(fn () => ($this->darDeBaja)([$lote], $this->administrador))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->darDeBaja)([$lote], $this->vendedor))->toThrow(AuthorizationException::class);

    $this->registro->update(['vigencia_hasta' => '2026-11-17']);
    expect(fn () => ($this->darDeBaja)([$lote]))->toThrow(AuthorizationException::class);
    expect($lote->fresh()->cantidad_actual)->toBe(10);
});

it('exige el gestor, el certificado y un día de entrega que no sea futuro', function (array $datos, string $mensaje) {
    $lote = ($this->lote)($this->medicamento, '2026-12-01');

    expect(fn () => ($this->darDeBaja)([$lote], ...$datos))->toThrow(BajaRechazada::class, $mensaje);
    expect(ActaBaja::count())->toBe(0);
})->with([
    'sin gestor' => [['gestor' => ' '], 'nombre del gestor'],
    'gestor con correo' => [['gestor' => 'Ecoresiduos, ventas@eco.com'], 'solo el nombre de la empresa'],
    'gestor con celular' => [['gestor' => 'Juan Pérez cel 313 452 6797'], 'solo el nombre de la empresa'],
    'gestor con cédula' => [['gestor' => 'Juan Pérez CC 1.117.234.567'], 'solo el nombre de la empresa'],
    'sin certificado' => [['certificado' => ''], 'número del certificado'],
    'certificado con símbolos' => [['certificado' => '<script>'], 'número del certificado'],
    'entrega futura' => [['entregadoEl' => '2026-11-19'], 'día en que se entregaron'],
    'entrega de hace más de un año' => [['entregadoEl' => '2025-11-17'], 'día en que se entregaron'],
    'fecha inválida' => [['entregadoEl' => '2026-02-30'], 'día en que se entregaron'],
]);

it('sin lotes marcados no hay acta', function () {
    expect(fn () => ($this->darDeBaja)([]))->toThrow(BajaRechazada::class, 'Marque los lotes');
});

it('la misma baja enviada dos veces se registra una; la misma clave con otros lotes se rechaza', function () {
    $uno = ($this->lote)($this->medicamento, '2026-12-01', numero: 'A');
    $dos = ($this->lote)($this->medicamento, '2026-12-02', numero: 'B');

    $primera = ($this->darDeBaja)([$uno], clave: 'MISMA');
    $otra = ($this->darDeBaja)([$uno], clave: 'MISMA');

    expect($otra->id)->toBe($primera->id)->and(ActaBaja::count())->toBe(1)->and(MovimientoInventario::count())->toBe(1)
        ->and(fn () => ($this->darDeBaja)([$uno, $dos], clave: 'MISMA'))->toThrow(BajaRechazada::class, 'ya registró otra baja');
    expect($dos->fresh()->cantidad_actual)->toBe(10);
});

it('el acta no se corrige ni se borra, ni por el modelo ni por la base', function () {
    $acta = ($this->darDeBaja)([($this->lote)($this->medicamento, '2026-12-01')]);
    $item = $acta->items()->first();

    expect(fn () => $acta->forceFill(['gestor' => 'Otro'])->save())->toThrow(ActaInmutable::class)
        ->and(fn () => $item->delete())->toThrow(ActaInmutable::class)
        ->and(fn () => DB::table('actas_baja')->where('id', $acta->id)->update(['gestor' => 'Otro']))->toThrow(QueryException::class, 'inmutable')
        ->and(fn () => DB::table('acta_baja_items')->where('id', $item->id)->delete())->toThrow(QueryException::class, 'inmutable')
        ->and(fn () => DB::table('acta_baja_items')->where('id', $item->id)->update(['cantidad' => 1]))->toThrow(QueryException::class, 'inmutable')
        ->and(fn () => DB::table('actas_baja')->where('id', $acta->id)->delete())->toThrow(QueryException::class, 'inmutable');
});

it('el gestor puede llevar su NIT', function () {
    $acta = ($this->darDeBaja)([($this->lote)($this->medicamento, '2026-12-01')], gestor: 'Ecoresiduos del Sur S.A.S. NIT 900.123.456-7');

    expect($acta->gestor)->toBe('Ecoresiduos del Sur S.A.S. NIT 900.123.456-7');
});

it('si el lote cambió desde que se vio (un ajuste, una venta), la baja se rechaza: el acta no puede decir otras unidades', function () {
    $lote = ($this->lote)($this->medicamento, '2026-12-01', 10, numero: 'CAMBIO');
    $visto = [$lote->id => $lote->fresh()->version];
    app(AjustarLote::class)->handle($lote->id, 2, 'Aparecieron dos cajas', 'AJ-1', $this->regente->id);

    expect(fn () => app(DarDeBajaPorVencimiento::class)->handle($visto, 'Ecoresiduos', 'CDF-1', '2026-11-18', 'B-1', $this->regente->id, $this->hoy))
        ->toThrow(BajaRechazada::class, 'CAMBIO cambió desde que abrió la lista');
    expect($lote->fresh()->cantidad_actual)->toBe(12)->and(ActaBaja::count())->toBe(0);
});

it('el día de la entrega tiene que ser posterior al último día de venta de cada lote', function () {
    $lote = ($this->lote)($this->medicamento, '2026-12-01', numero: 'V-NOV');   // último día de venta: 01/11/2026

    expect(fn () => ($this->darDeBaja)([$lote], entregadoEl: '2026-11-01'))->toThrow(BajaRechazada::class, 'V-NOV se vendía hasta el 01/11/2026');
    expect(($this->darDeBaja)([$lote], entregadoEl: '2026-11-02')->entregado_el->format('Y-m-d'))->toBe('2026-11-02');
});

it('la misma clave con otro gestor, certificado o día se rechaza: no devuelve un acta con otros datos', function (array $otro) {
    $lote = ($this->lote)($this->medicamento, '2026-12-01');
    ($this->darDeBaja)([$lote], clave: 'MISMA', entregadoEl: '2026-11-17');

    expect(fn () => ($this->darDeBaja)([$lote], ...[...['clave' => 'MISMA', 'entregadoEl' => '2026-11-17'], ...$otro]))->toThrow(BajaRechazada::class, 'ya registró otra baja');
})->with([
    'otro gestor' => [['gestor' => 'Otro gestor S.A.S.']],
    'otro certificado' => [['certificado' => 'CDF-OTRO']],
    'otro día' => [['entregadoEl' => '2026-11-18']],
]);

it('un lote de otra droguería no existe para esta', function () {
    $otra = Drogueria::factory()->create();
    $ajeno = Lote::factory()->deProducto(Producto::factory()->deDrogueria($otra)->create()->id, $otra->id)->conUnidades(10)->venceEl('2026-12-01')->create();

    expect(fn () => ($this->darDeBaja)([$ajeno]))->toThrow(BajaRechazada::class, 'no existe');
    expect(Lote::withoutGlobalScopes()->find($ajeno->id)->cantidad_actual)->toBe(10);
});

it('si el registro no está vigente el día de la baja, no firma el acta', function () {
    $lote = ($this->lote)($this->medicamento, '2026-12-01');
    $this->mock(ConsultaPersonalSanitario::class)->shouldReceive('registroVigente')->andReturnNull();

    expect(fn () => ($this->darDeBaja)([$lote]))->toThrow(BajaRechazada::class, 'no está vigente');
    expect(ActaBaja::count())->toBe(0);
});

it('un producto borrado del catálogo se puede dar de baja cuando sale de la venta', function () {
    $lote = ($this->lote)($this->panales, '2026-11-10', 3, numero: 'BORRADO');
    $this->panales->delete();

    $acta = ($this->darDeBaja)([$lote]);

    expect(ActaBajaItem::query()->where('acta_baja_id', $acta->id)->sole()->producto_nombre)->toBe('Pañales etapa 3 (retirado del catálogo)');
});

it('desde la pantalla: lo de un producto borrado se puede marcar para la baja', function () {
    $lote = ($this->lote)($this->panales, '2026-11-10', 3, numero: 'BORRADO');
    $this->panales->delete();

    Livewire::actingAs($this->regente)->test(PantallaVencimientos::class)
        ->assertSeeInOrder(['Pañales etapa 3', '(retirado del catálogo)'])
        ->assertDontSeeHtml('href="'.route('panel.inventario.lotes', $this->panales->id).'"')
        ->assertSeeHtml('id="baja-'.$lote->id.'"');
});

it('la hora no cambia el día: a las 8 de la noche en Florencia ya es mañana en UTC, y sigue siendo hoy', function () {
    ($this->lote)($this->medicamento, '2026-12-18', numero: 'HOY');   // último día de venta: 18/11/2026
    $nocheEnUtc = new DateTimeImmutable('2026-11-19 01:00', new DateTimeZone('UTC'));

    expect(($this->resumen)(app(Vencimientos::class)->porSalirDeLaVenta($nocheEnUtc)))->toBe([['HOY', 0, 30]]);
});

// --- El mostrador ------------------------------------------------------------------

it('si hay unidades pero ninguna vendible, el mensaje dice que están vencidas o por vencer, no que no hay', function () {
    ($this->lote)($this->medicamento, '2026-12-01', 4);
    // Un lote bloqueado tampoco se vende, pero no es «vencido o por vencer»: no se cuenta.
    Lote::factory()->deProducto($this->medicamento->id, $this->drogueria->id)->conUnidades(3)->venceEl('2026-12-01')->bloqueado()->create();
    $vender = fn (int $productoId) => app(DescontarPorFefo::class)->handle([$productoId => 1], $this->hoy, $this->vendedor->id, 'venta_mostrador', 'V-'.$productoId);

    try {
        $vender($this->medicamento->id);
        $this->fail('Tenía que rechazar la venta.');
    } catch (StockInsuficiente $e) {
        expect([$e->vendibles, $e->fueraDeVenta])->toBe([0, 4])->and($e->getMessage())->toContain('otras 4 unidades vencidas o por vencer');
    }

    try {
        $vender($this->panales->id);
        $this->fail('Tenía que rechazar la venta.');
    } catch (StockInsuficiente $e) {
        expect($e->fueraDeVenta)->toBe(0)->and($e->getMessage())->not->toContain('vencidas');
    }
});

it('con unas vendibles y otras vencidas, dice cuántas de cada una', function () {
    ($this->lote)($this->medicamento, '2027-06-30', 2);
    ($this->lote)($this->medicamento, '2026-12-01', 4);

    try {
        app(DescontarPorFefo::class)->handle([$this->medicamento->id => 5], $this->hoy, $this->vendedor->id, 'venta_mostrador', 'V-MIX');
        $this->fail('Tenía que rechazar la venta.');
    } catch (StockInsuficiente $e) {
        expect([$e->vendibles, $e->fueraDeVenta])->toBe([2, 4]);
    }
});

// --- Las pantallas -----------------------------------------------------------------

it('desde la pantalla: el regente marca los vencidos, registra la baja y ve el acta', function () {
    $vencido = ($this->lote)($this->medicamento, '2026-12-01', 10, '1500.00', 'V-77');
    ($this->lote)($this->medicamento, '2027-01-10', 5, numero: 'PRONTO');
    // Ya tuvo un ajuste: su versión no es la inicial.
    app(AjustarLote::class)->handle($vencido->id, -1, 'Una caja rota', 'AJ-77', $this->regente->id);

    $pantalla = Livewire::actingAs($this->regente)->test(PantallaVencimientos::class)
        ->assertSeeInOrder(['En los próximos 30 días', 'PRONTO', 'Fuera de la venta', 'V-77'])
        ->set(['seleccion' => ["{$vencido->id}:{$vencido->fresh()->version}"], 'gestor' => 'Ecoresiduos del Sur', 'certificado' => 'CDF-9'])
        ->call('darDeBaja')
        ->assertHasNoErrors();

    $acta = ActaBaja::query()->sole();
    $pantalla->assertSee("acta de baja n.º {$acta->id}");
    expect($vencido->fresh()->cantidad_actual)->toBe(0);

    $this->actingAs($this->regente)->get(route('panel.inventario.baja', $acta->id))
        ->assertOk()->assertSeeInOrder(['Ecoresiduos del Sur', 'CDF-9', 'RF-445566', $this->nombreMedicamento, 'V-77', '$ 13.500']);
});

it('desde la pantalla: un error de la baja se muestra en el formulario', function () {
    ($this->lote)($this->medicamento, '2026-12-01');

    Livewire::actingAs($this->regente)->test(PantallaVencimientos::class)
        ->set(['seleccion' => [], 'gestor' => 'Ecoresiduos', 'certificado' => 'CDF-9'])
        ->call('darDeBaja')
        ->assertHasErrors(['lotes']);
});

it('desde la pantalla: quien ve el inventario ve los vencimientos sin poder dar de baja; el domiciliario recibe 403', function () {
    $vencido = ($this->lote)($this->medicamento, '2026-12-01', numero: 'V-77');
    $domiciliario = User::factory()->deDrogueria($this->drogueria)->create();
    $domiciliario->assignRole(RolBase::Domiciliario->value);

    Livewire::actingAs($this->vendedor)->test(PantallaVencimientos::class)
        ->assertSee('V-77')
        ->assertDontSeeHtml('wire:model="seleccion"')
        ->assertDontSee('Registrar la baja')
        ->set(['seleccion' => ["{$vencido->id}:{$vencido->fresh()->version}"], 'gestor' => 'Ecoresiduos', 'certificado' => 'CDF-9'])
        ->call('darDeBaja')
        ->assertHasErrors(['lotes']);
    expect($vencido->fresh()->cantidad_actual)->toBe(10);

    $this->actingAs($domiciliario)->get(route('panel.inventario.vencimientos'))->assertForbidden();
});

it('el tablero muestra lo que sale de la venta en 30 días, el de más valor primero, y cuántos esperan la baja', function () {
    ($this->lote)($this->medicamento, '2027-01-10', 2, '1000.00', 'POCO');
    ($this->lote)($this->medicamento, '2027-01-15', 20, '1000.00', 'MUCHO');
    ($this->lote)($this->medicamento, '2027-02-15', 50, '1000.00', 'EN-59-DIAS');
    ($this->lote)($this->medicamento, '2026-12-01', 1, numero: 'YA-SALIO');

    Livewire::actingAs($this->administrador)->test(AlertaVencimientos::class)
        ->assertSee('1 lote ya salió de la venta')
        ->assertSee('2 lotes, $ 22.000 a costo')
        ->assertSeeInOrder(['MUCHO', 'POCO'])
        ->assertDontSee('EN-59-DIAS');
});

it('desde la pantalla: si el lote cambió, el error se ve y la marca se quita', function () {
    $lote = ($this->lote)($this->medicamento, '2026-12-01', numero: 'V-88');
    $pantalla = Livewire::actingAs($this->regente)->test(PantallaVencimientos::class)
        ->set(['seleccion' => ["{$lote->id}:{$lote->fresh()->version}"], 'gestor' => 'Ecoresiduos', 'certificado' => 'CDF-9']);

    app(AjustarLote::class)->handle($lote->id, -1, 'Una caja rota', 'AJ-9', $this->regente->id);

    $pantalla->call('darDeBaja')->assertHasErrors(['lotes'])->assertSet('seleccion', []);
    expect(ActaBaja::count())->toBe(0);
});

it('desde la pantalla: si otro ya dio de baja todo, el error se ve aunque la lista quede vacía', function () {
    $lote = ($this->lote)($this->medicamento, '2026-12-01', numero: 'V-99');
    $pantalla = Livewire::actingAs($this->regente)->test(PantallaVencimientos::class)
        ->set(['seleccion' => ["{$lote->id}:{$lote->fresh()->version}"], 'gestor' => 'Ecoresiduos', 'certificado' => 'CDF-9']);

    ($this->darDeBaja)([$lote], clave: 'OTRA-PANTALLA');

    $pantalla->call('darDeBaja')
        ->assertHasErrors(['lotes'])
        ->assertSee('No hay lotes fuera de la venta')
        ->assertSeeHtml('id="lotes-error"');
});

it('desde la pantalla: un lote de control especial no se puede marcar', function () {
    $controlado = Producto::factory()->medicamento(CondicionVenta::ControlEspecial)->create();
    $lote = ($this->lote)($controlado, '2026-12-01', numero: 'CE-9');

    Livewire::actingAs($this->regente)->test(PantallaVencimientos::class)
        ->assertSee('CE-9')
        ->assertSee('Control especial: trámite propio')
        ->assertDontSeeHtml('id="baja-'.$lote->id.'"');
});

it('el tablero está en el inicio del panel para quien ve el inventario, y no para el domiciliario', function () {
    ($this->lote)($this->medicamento, '2027-01-10', 2, numero: 'PRONTO');
    $domiciliario = User::factory()->deDrogueria($this->drogueria)->create();
    $domiciliario->assignRole(RolBase::Domiciliario->value);

    $this->actingAs($this->regente)->get(route('panel.inicio'))->assertOk()->assertSee('Ver los vencimientos')->assertSee('PRONTO');
    $this->actingAs($domiciliario)->get(route('panel.inicio'))->assertOk()->assertDontSee('Ver los vencimientos');
});
