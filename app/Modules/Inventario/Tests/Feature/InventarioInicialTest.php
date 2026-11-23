<?php

use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\CerrarInventarioInicial;
use App\Modules\Inventario\Actions\DarDeBajaPorVencimiento;
use App\Modules\Inventario\Actions\RegistrarEntrada;
use App\Modules\Inventario\Actions\RegistrarInventarioInicial;
use App\Modules\Inventario\Consultas\LotesVendibles;
use App\Modules\Inventario\Consultas\Vencimientos;
use App\Modules\Inventario\Data\EntradaDeLote;
use App\Modules\Inventario\Data\InventarioDeEstantes;
use App\Modules\Inventario\Data\LineaDeInventarioInicial;
use App\Modules\Inventario\Data\LoteEnRiesgo;
use App\Modules\Inventario\Enums\OrigenLote;
use App\Modules\Inventario\Exceptions\ActaInmutable;
use App\Modules\Inventario\Exceptions\BajaRechazada;
use App\Modules\Inventario\Exceptions\EntradaRechazada;
use App\Modules\Inventario\Exceptions\InventarioInicialRechazado;
use App\Modules\Inventario\Livewire\ActaDeBaja as PantallaActaDeBaja;
use App\Modules\Inventario\Livewire\CargarInventarioInicial;
use App\Modules\Inventario\Models\InventarioInicial;
use App\Modules\Inventario\Models\InventarioInicialItem;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\Proveedor;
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
 * El inventario inicial (HU-05.7, ADR-16): lo que ya está en los estantes el
 * día que arranca el sistema, lote por lote, con un acta que firma el regente.
 */

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->regente = User::factory()->deDrogueria($this->drogueria)->create();
    $this->registro = PersonalSanitario::factory()->for($this->regente, 'usuario')->create(['numero_registro' => 'RF-445566']);
    $this->regente->assignRole(RolBase::DirectorTecnico->value);
    $this->regente->forceFill(['two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();
    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);

    // Nombres fijos: la factory los sortea.
    $this->losartan = Producto::factory()->medicamento()->create(['nombre' => 'LOSARTAN 50 MG']);
    $this->panales = Producto::factory()->create(['nombre' => 'Pañales etapa 3']);
    $this->hoy = new DateTimeImmutable('2026-11-23 10:30:00');
    $this->linea = fn (array $cambios = []): LineaDeInventarioInicial => new LineaDeInventarioInicial(...[
        'productoId' => $this->losartan->id, 'numeroLote' => ' l2026a ', 'vencimiento' => '30/06/2027', 'cantidad' => '24', 'costoUnitario' => '1850,50', ...$cambios,
    ]);
    $this->registrar = fn (?array $lineas = null, array $cambios = []): InventarioInicial => app(RegistrarInventarioInicial::class)->handle(new InventarioDeEstantes(...[
        'lineas' => $lineas ?? [($this->linea)()], 'registradoPor' => $this->regente->id, 'hoy' => $this->hoy, ...$cambios,
    ]));
});

it('deja el acta firmada por el regente y el lote entra con su movimiento de inventario inicial', function () {
    $acta = ($this->registrar)();
    $item = $acta->items->sole();
    $lote = Lote::sole();
    $movimiento = MovimientoInventario::sole();

    expect($acta)->registrado_por->toBe($this->regente->id)->registro_firmante->toBe('RF-445566')->correlation_id->not->toBeEmpty()
        ->and($item)->resultado->toBe(InventarioInicialItem::APTO)->lote_id->toBe($lote->id)->numero_lote->toBe('L2026A')
        ->costo_unitario->toBe('1850.50')->motivo->toBeNull()->registro_vigente->toBeTrue()
        ->producto_nombre->toBe($this->losartan->maestro->nombre_comercial)
        ->and($lote)->origen->toBe(OrigenLote::InventarioInicial)->proveedor_id->toBeNull()->cantidad_actual->toBe(24)
        ->and($movimiento)->tipo->toBe(TipoMovimiento::InventarioInicial)->documento_tipo->toBe('inventario_inicial')
        ->documento_id->toBe((string) $acta->id)->cantidad->toBe(24)->saldo_nuevo->toBe(24)
        ->and(app(LotesVendibles::class)->de([$this->losartan->id], $this->hoy)->count())->toBe(1);
});

it('el costo se escribe si se sabe: vacío, el lote entra sin costo', function () {
    ($this->registrar)([($this->linea)(['costoUnitario' => ''])]);

    expect(Lote::sole()->costo_unitario)->toBeNull()
        ->and(InventarioInicialItem::sole()->costo_unitario)->toBeNull();
});

it('un lote vencido o sin vida útil queda en el acta como no apto: entra para la baja y no se vende', function (string $vence, string $porQue) {
    $acta = ($this->registrar)([($this->linea)(['vencimiento' => $vence]), ($this->linea)(['numeroLote' => 'BUENO'])]);

    [$noApto, $apto] = [$acta->items[0], $acta->items[1]];
    expect($noApto)->resultado->toBe(InventarioInicialItem::NO_APTO)->motivo->toContain('para la baja')->toContain($vence)->toContain($porQue)->lote_id->not->toBeNull()
        ->and($apto->resultado)->toBe(InventarioInicialItem::APTO)
        ->and(app(LotesVendibles::class)->de([$this->losartan->id], $this->hoy)->pluck('numero_lote')->all())->toBe(['BUENO'])
        ->and(collect(app(Vencimientos::class)->fueraDeLaVenta($this->hoy))->pluck('lote.id')->all())->toBe([$noApto->lote_id]);
})->with(['vencido' => ['31/10/2026', 'Venció el'], 'sin los 30 días de vida útil' => ['10/12/2026', 'no alcanza la vida útil']]);

it('el no apto sin costo se puede dar de baja, y el acta de baja dice «sin costo»', function () {
    $acta = ($this->registrar)([($this->linea)(['vencimiento' => '31/10/2026', 'costoUnitario' => ''])]);
    $lote = Lote::query()->findOrFail($acta->items->sole()->lote_id);

    $riesgo = collect(app(Vencimientos::class)->fueraDeLaVenta($this->hoy))->sole();
    expect($riesgo->sinCosto)->toBeTrue()->and($riesgo->valorParaLeer())->toBe('sin costo');

    $baja = app(DarDeBajaPorVencimiento::class)->handle([$lote->id => $lote->version], 'Ecoresiduos del Sur', 'CDF-7', '2026-11-23', 'B-1', $this->regente->id, $this->hoy);
    expect($baja->items->sole()->costo_unitario)->toBeNull()->and($lote->fresh()->cantidad_actual)->toBe(0);
    Livewire::actingAs($this->regente)->test(PantallaActaDeBaja::class, ['acta' => $baja->id])->assertSee('sin costo');
});

it('con el registro INVIMA no vigente queda en el acta como no apto y no entra al inventario', function () {
    $cancelado = Producto::factory()->deMaestro(CatalogoMaestro::factory()->create(['estado_registro' => 'Cancelado']))->create();

    $acta = ($this->registrar)([($this->linea)(['productoId' => $cancelado->id])]);

    expect($acta->items->sole())->resultado->toBe(InventarioInicialItem::NO_APTO)->lote_id->toBeNull()->registro_vigente->toBeFalse()
        ->motivo->toContain('Registro INVIMA no vigente')
        ->and(Lote::count())->toBe(0)->and(MovimientoInventario::count())->toBe(0);
});

it('un medicamento por clasificar o de control especial no se registra por aquí, y no queda nada', function (Closure $producto, string $mensaje) {
    try {
        ($this->registrar)([($this->linea)(), ($this->linea)(['productoId' => $producto()])]);
        $this->fail('Debió rechazarse');
    } catch (InventarioInicialRechazado $rechazo) {
        expect($rechazo->getMessage())->toContain($mensaje)->and($rechazo->linea)->toBe(1)->and($rechazo->campo)->toBe('productoId');
    }
    expect(InventarioInicial::count())->toBe(0);
})->with([
    'por clasificar' => [fn () => Producto::factory()->deMaestro(CatalogoMaestro::factory()->porClasificar()->create())->create()->id, 'por clasificar'],
    'control especial' => [fn () => Producto::factory()->medicamento(CondicionVenta::ControlEspecial)->create()->id, 'control especial'],
]);

it('un producto de otra droguería o retirado del catálogo no se registra', function () {
    $ajeno = Producto::factory()->deDrogueria(Drogueria::factory()->create())->create();
    enDrogueria($this->drogueria);
    $retirado = Producto::factory()->create(['nombre' => 'Toallas']);
    $retirado->delete();

    foreach ([$ajeno->id, $retirado->id] as $productoId) {
        expect(fn () => ($this->registrar)([($this->linea)(['productoId' => $productoId])]))->toThrow(InventarioInicialRechazado::class, 'Elija el producto');
    }
    expect(InventarioInicial::count())->toBe(0);
});

it('si el producto se retira entre la revisión y el registro, no queda nada y se dice por qué', function () {
    // Sin devolver nada: un listener de `creating` que devuelve algo detiene a los demás (la droguería, el correlation_id).
    InventarioInicial::creating(function (): void {
        Producto::query()->whereKey($this->losartan->id)->delete();
    });

    expect(fn () => ($this->registrar)())->toThrow(InventarioInicialRechazado::class)
        ->and(InventarioInicial::count())->toBe(0)->and(Lote::count())->toBe(0);
});

describe('mientras está abierto, y el cierre', function () {
    it('mientras está abierto se registran tantas actas como haga falta, también del mismo producto', function () {
        ($this->registrar)();
        ($this->registrar)([($this->linea)(['numeroLote' => 'OLVIDADO'])]);

        expect(InventarioInicial::count())->toBe(2)->and(Lote::query()->where('producto_id', $this->losartan->id)->count())->toBe(2);
    });

    it('el regente lo cierra, firmado; después no entra nada más por aquí', function () {
        ($this->registrar)();
        $cierre = app(CerrarInventarioInicial::class)->handle($this->regente->id, $this->hoy);

        expect($cierre)->cerrado_por->toBe($this->regente->id)->registro_firmante->toBe('RF-445566')
            ->and(RegistroAuditoria::query()->where('accion', 'inventario_inicial.cerrado')->sole()->user_id)->toBe($this->regente->id)
            ->and(fn () => ($this->registrar)([($this->linea)(['numeroLote' => 'TARDE'])]))->toThrow(InventarioInicialRechazado::class, 'se cerró')
            ->and(fn () => app(CerrarInventarioInicial::class)->handle($this->regente->id, $this->hoy))->toThrow(InventarioInicialRechazado::class, 'ya está cerrado')
            ->and(InventarioInicial::count())->toBe(1);
    });

    it('si se cierra entre la revisión y el registro, el acta no entra', function () {
        $cerrado = false;
        DB::listen(function ($consulta) use (&$cerrado): void {
            if (! $cerrado && str_starts_with($consulta->sql, 'select * from `cierres_inventario_inicial`')) {
                $cerrado = true;
                DB::table('cierres_inventario_inicial')->insert(['drogueria_id' => $this->drogueria->id, 'cerrado_por' => $this->regente->id, 'registro_firmante' => 'RF-445566', 'cerrado_at' => now(), 'correlation_id' => 'x']);
            }
        });

        expect(fn () => ($this->registrar)())->toThrow(InventarioInicialRechazado::class, 'se acaba de cerrar')
            ->and(InventarioInicial::count())->toBe(0);
    });

    it('solo el regente lo cierra', function () {
        expect(fn () => app(CerrarInventarioInicial::class)->handle($this->administrador->id, $this->hoy))->toThrow(AuthorizationException::class);
    });
});

it('cada acta queda en la bitácora a nombre del regente', function () {
    $acta = ($this->registrar)([($this->linea)(), ($this->linea)(['numeroLote' => 'VIEJO', 'vencimiento' => '31/10/2026'])]);

    expect(RegistroAuditoria::query()->where('accion', 'inventario_inicial.registrado')->sole())
        ->user_id->toBe($this->regente->id)->modelo_id->toEqual($acta->id)
        ->despues_json->toMatchArray(['lotes' => 2, 'no_aptos' => 1, 'registro_firmante' => 'RF-445566']);
});

it('un vencimiento de hace más de 5 años casi seguro es un año mal escrito: se rechaza', function () {
    expect(fn () => ($this->registrar)([($this->linea)(['vencimiento' => '30/06/2017'])]))->toThrow(InventarioInicialRechazado::class, 'más de 5 años');
});

it('las observaciones no admiten documentos, teléfonos ni correos', function (string $observaciones) {
    expect(fn () => ($this->registrar)(null, ['observaciones' => $observaciones]))->toThrow(InventarioInicialRechazado::class, 'no pueden llevar');
})->with(['cédula' => ['Contó Juan 1.117.234.567'], 'celular' => ['Llamar al 313 452 6797'], 'correo' => ['avisar a alguien@correo.com']]);

it('la baja de un vencido del inventario inicial no puede decir que se entregó antes de que entrara', function () {
    $acta = ($this->registrar)([($this->linea)(['vencimiento' => '31/10/2026'])]);
    $lote = Lote::query()->findOrFail($acta->items->sole()->lote_id);

    expect(fn () => app(DarDeBajaPorVencimiento::class)->handle([$lote->id => $lote->version], 'Ecoresiduos del Sur', 'CDF-7', '2026-11-05', 'B-2', $this->regente->id, $this->hoy))
        ->toThrow(BajaRechazada::class, 'entró al inventario el 23/11/2026');
});

it('lo sin costo va primero en la alerta, por su último día de venta, y el total dice cuántos no tienen costo', function () {
    $proveedor = Proveedor::factory()->autorizado()->create();
    Lote::factory()->deProducto($this->panales->id, $this->drogueria->id)->conUnidades(10)->venceEl('2026-12-01')->create(['proveedor_id' => $proveedor->id, 'costo_unitario' => '9000.00']);
    ($this->registrar)([($this->linea)(['productoId' => $this->panales->id, 'numeroLote' => 'SIN', 'vencimiento' => '15/12/2026', 'costoUnitario' => ''])]);

    $porSalir = app(Vencimientos::class)->porSalirDeLaVenta($this->hoy);

    expect(array_map(fn ($l) => $l->lote->numero_lote, $porSalir))->toBe(['SIN', Lote::query()->where('numero_lote', '!=', 'SIN')->sole()->numero_lote])
        ->and(LoteEnRiesgo::totalParaLeer($porSalir))->toBe('$ 90.000 a costo y 1 sin costo');
});

it('varios lotes del mismo producto van en una sola acta; el mismo lote dos veces no', function () {
    $acta = ($this->registrar)([($this->linea)(), ($this->linea)(['numeroLote' => 'L2026B']), ($this->linea)(['productoId' => $this->panales->id])]);
    expect($acta->items)->toHaveCount(3)->and(Lote::count())->toBe(3);

    expect(fn () => ($this->registrar)([($this->linea)(['productoId' => Producto::factory()->create()->id]), ($this->linea)(['productoId' => Producto::query()->latest('id')->first()->id])]))
        ->toThrow(InventarioInicialRechazado::class, 'ya está en el lote 1');
});

it('los datos mal escritos no guardan nada y dicen qué corregir', function (array $cambios, string $campo) {
    try {
        ($this->registrar)([($this->linea)($cambios)]);
        $this->fail('Debió rechazarse');
    } catch (InventarioInicialRechazado $rechazo) {
        expect($rechazo->campo)->toBe($campo)->and($rechazo->linea)->toBe(0)->and($rechazo->getMessage())->not->toBeEmpty();
    }
    expect(InventarioInicial::count())->toBe(0)->and(Lote::count())->toBe(0);
})->with([
    'sin producto' => [['productoId' => null], 'productoId'],
    'sin lote' => [['numeroLote' => '  '], 'numeroLote'],
    'vencimiento ilegible' => [['vencimiento' => 'junio'], 'vencimiento'],
    'vencimiento a más de 10 años' => [['vencimiento' => '30/06/2072'], 'vencimiento'],
    'cantidad cero' => [['cantidad' => '0'], 'cantidad'],
    'cantidad con decimales' => [['cantidad' => '2,5'], 'cantidad'],
    'costo con puntos de miles' => [['costoUnitario' => '1.850'], 'costoUnitario'],
]);

it('solo el regente con su registro vigente firma: el administrador no, ni un regente con el registro vencido', function () {
    expect(fn () => ($this->registrar)(null, ['registradoPor' => $this->administrador->id]))->toThrow(AuthorizationException::class);

    $this->registro->forceFill(['vigencia_hasta' => '2026-11-22'])->save();
    expect(fn () => ($this->registrar)())->toThrow(AuthorizationException::class)
        ->and(InventarioInicial::count())->toBe(0);

    // Vigente hoy, pero no el día del acta: la firma es de ese día.
    $this->registro->forceFill(['vigencia_hasta' => now()->toDateString()])->save();
    expect(fn () => ($this->registrar)(null, ['hoy' => now()->addDay()->toImmutable()]))->toThrow(InventarioInicialRechazado::class, 'no está vigente hoy');
});

it('el mismo formulario enviado dos veces devuelve la misma acta y no duplica el inventario', function () {
    $primera = ($this->registrar)(null, ['claveIdempotencia' => 'clave-1']);
    $segunda = ($this->registrar)(null, ['claveIdempotencia' => 'clave-1']);

    expect($segunda->id)->toBe($primera->id)->and(Lote::count())->toBe(1)->and(MovimientoInventario::count())->toBe(1);
});

it('el acta es inmutable en el modelo y en la base', function () {
    $acta = ($this->registrar)();

    expect(fn () => $acta->forceFill(['observaciones' => 'otra'])->save())->toThrow(ActaInmutable::class)
        ->and(fn () => DB::table('inventarios_iniciales')->where('id', $acta->id)->update(['observaciones' => 'otra']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('inventario_inicial_items')->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('cierres_inventario_inicial')->insert(['drogueria_id' => $this->drogueria->id, 'cerrado_por' => $this->regente->id, 'registro_firmante' => 'X', 'cerrado_at' => now(), 'correlation_id' => 'x']))->not->toThrow(QueryException::class)
        ->and(fn () => DB::table('cierres_inventario_inicial')->delete())->toThrow(QueryException::class);
});

it('la base no admite un apto sin lote, ni un no apto sin motivo', function () {
    $acta = ($this->registrar)();
    $base = ['drogueria_id' => $this->drogueria->id, 'inventario_inicial_id' => $acta->id, 'producto_id' => $this->losartan->id, 'producto_nombre' => 'X',
        'numero_lote' => 'Z', 'fecha_vencimiento' => '2027-06-30', 'vencimiento_solo_mes' => false, 'cantidad' => 1, 'registro_vigente' => true, 'requeria_frio' => false];
    $lote = $acta->items->sole()->lote_id;

    expect(fn () => DB::table('inventario_inicial_items')->insert([...$base, 'resultado' => 'apto', 'lote_id' => null]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('inventario_inicial_items')->insert([...$base, 'resultado' => 'no_apto', 'motivo' => null]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('inventario_inicial_items')->insert([...$base, 'resultado' => 'no_apto', 'motivo' => 'x', 'registro_vigente' => false, 'lote_id' => $lote]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('inventario_inicial_items')->insert([...$base, 'resultado' => 'apto', 'lote_id' => $lote]))->toThrow(QueryException::class);
});

describe('el camino de los lotes (ADR-16)', function () {
    beforeEach(function () {
        $this->proveedor = Proveedor::factory()->autorizado()->create();
        $this->entrada = fn (array $cambios = []): EntradaDeLote => new EntradaDeLote(...[
            'productoId' => $this->panales->id, 'proveedorId' => null, 'numeroLote' => 'L1', 'fechaVencimiento' => new DateTimeImmutable('2027-06-30'),
            'cantidad' => 5, 'costoUnitario' => null, 'documento' => '1', 'recibidoPor' => $this->regente->id, 'hoy' => $this->hoy,
            'tipo' => TipoMovimiento::InventarioInicial, ...$cambios,
        ]);
    });

    it('una compra sigue exigiendo proveedor, costo y vida útil; el inventario inicial no admite proveedor', function () {
        $compra = ['tipo' => TipoMovimiento::EntradaCompra];
        expect(fn () => app(RegistrarEntrada::class)->handle(($this->entrada)([...$compra, 'costoUnitario' => '100'])))->toThrow(EntradaRechazada::class)
            ->and(fn () => app(RegistrarEntrada::class)->handle(($this->entrada)([...$compra, 'proveedorId' => $this->proveedor->id])))->toThrow(EntradaRechazada::class)
            ->and(fn () => app(RegistrarEntrada::class)->handle(($this->entrada)([...$compra, 'proveedorId' => $this->proveedor->id, 'costoUnitario' => '100', 'fechaVencimiento' => new DateTimeImmutable('2026-11-01')])))->toThrow(EntradaRechazada::class)
            ->and(fn () => app(RegistrarEntrada::class)->handle(($this->entrada)(['proveedorId' => $this->proveedor->id])))->toThrow(EntradaRechazada::class, 'no viene de un proveedor')
            ->and(fn () => app(RegistrarEntrada::class)->handle(($this->entrada)(['tipo' => TipoMovimiento::AjustePositivo])))->toThrow(EntradaRechazada::class, 'compra o por inventario inicial')
            ->and(fn () => app(RegistrarEntrada::class)->handle(($this->entrada)(['productoId' => Producto::factory()->deMaestro(CatalogoMaestro::factory()->porClasificar()->create())->create()->id])))->toThrow(EntradaRechazada::class, 'por clasificar')
            ->and(fn () => app(RegistrarEntrada::class)->handle(($this->entrada)(['productoId' => Producto::factory()->medicamento(CondicionVenta::ControlEspecial)->create()->id])))->toThrow(EntradaRechazada::class, 'control especial');
    });

    it('la base no admite un lote de compra sin proveedor o sin costo, ni uno inicial con proveedor', function () {
        $lote = app(RegistrarEntrada::class)->handle(($this->entrada)());

        expect(fn () => DB::table('lotes')->where('id', $lote->id)->update(['origen' => 'compra']))->toThrow(QueryException::class)
            ->and(fn () => DB::table('lotes')->where('id', $lote->id)->update(['proveedor_id' => $this->proveedor->id]))->toThrow(QueryException::class)
            ->and(fn () => DB::table('lotes')->where('id', $lote->id)->update(['origen' => 'otro']))->toThrow(QueryException::class);
    });
});

describe('desde la pantalla', function () {
    it('el regente busca el producto, escribe sus lotes y firma: ve el acta', function () {
        $pantalla = Livewire::actingAs($this->regente)->test(CargarInventarioInicial::class)
            ->set('lineas.0.buscar', 'Pañales')
            ->assertSee('Pañales etapa 3')
            ->call('elegirProducto', 0, $this->panales->id)
            ->set('lineas.0.numeroLote', 'p-1')
            ->set('lineas.0.vencimiento', '30/06/2027')
            ->set('lineas.0.cantidad', '12')
            ->call('registrar')
            ->assertHasNoErrors()
            ->assertSee('Acta de inventario inicial #')
            ->assertSee('Entró al inventario')
            ->assertSee('sin costo')
            ->assertSee('registro RF-445566');

        expect(Lote::sole())->producto_id->toBe($this->panales->id)->cantidad_actual->toBe(12)->numero_lote->toBe('P-1');
        $pantalla->call('verActa', null)->assertSee('Firmar el acta y registrar')->assertSee('Actas de inventario inicial');
    });

    it('con el lector, un código que el catálogo conoce elige su producto; uno nuevo lo dice', function () {
        (new CodigoBarras)->forceFill(['codigo' => '07702123456780', 'producto_id' => $this->panales->id, 'asociado_por' => $this->regente->id])->save();

        Livewire::actingAs($this->regente)->test(CargarInventarioInicial::class)
            ->set('lineas.0.buscar', '7702123456780')
            ->call('escanear', 0)
            ->assertSet('lineas.0.productoId', $this->panales->id)
            ->call('agregarLinea')
            ->set('lineas.1.buscar', '7702999999992')
            ->call('escanear', 1)
            ->assertSet('lineas.1.productoId', null)
            ->assertSee('todavía no es de ningún producto');
    });

    it('lo que está mal se dice por lote, y no se guarda nada', function () {
        Livewire::actingAs($this->regente)->test(CargarInventarioInicial::class)
            ->call('elegirProducto', 0, $this->panales->id)
            ->set('lineas.0.numeroLote', 'P-1')
            ->set('lineas.0.vencimiento', 'junio')
            ->set('lineas.0.cantidad', '12')
            ->call('registrar')
            ->assertHasErrors('lineas.0.vencimiento')
            ->assertSee('Lote 1:');

        expect(InventarioInicial::count())->toBe(0);
    });

    it('quien ve el inventario consulta las actas, pero solo el regente registra', function () {
        $acta = ($this->registrar)();

        Livewire::actingAs($this->administrador)->test(CargarInventarioInicial::class)
            ->assertSee('lo registra y lo firma el regente')
            ->assertDontSee('Firmar el acta y registrar')
            ->assertSee("Acta #{$acta->id}");
        Livewire::withQueryParams(['acta' => $acta->id])->actingAs($this->administrador)->test(CargarInventarioInicial::class)
            ->assertSee("Acta de inventario inicial #{$acta->id}")
            ->assertSee('L2026A');
        $sinInventario = User::factory()->deDrogueria($this->drogueria)->create();
        $sinInventario->assignRole(RolBase::Domiciliario->value);
        Livewire::actingAs($sinInventario)->test(CargarInventarioInicial::class)->assertForbidden();
    });

    it('el regente cierra desde la pantalla; cerrado, ya no hay formulario', function () {
        ($this->registrar)();

        Livewire::actingAs($this->regente)->test(CargarInventarioInicial::class)
            ->assertSee('¿Terminó de contar todos los estantes?')
            ->call('cerrar')
            ->assertHasNoErrors()
            ->assertSee('El inventario inicial se cerró el')
            ->assertDontSee('Firmar el acta y registrar')
            ->assertDontSee('¿Terminó de contar');
    });

    it('la página está en el panel, y el menú la muestra a quien ve el inventario', function () {
        $this->actingAs($this->regente)->get(route('panel.inventario.inicial'))->assertOk()->assertSee('Inventario inicial');
    });
});
