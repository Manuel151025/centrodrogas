<?php

use App\Modules\Catalogo\Contracts\CodigosDeBarras;
use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Contracts\EstadoDeCodigo;
use App\Modules\Catalogo\Contracts\RegistroDelProducto;
use App\Modules\Catalogo\Data\Gtin;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\RegistrarRecepcion;
use App\Modules\Inventario\Data\LineaRecibida;
use App\Modules\Inventario\Data\RecepcionDeMercancia;
use App\Modules\Inventario\Enums\ResultadoRecepcion;
use App\Modules\Inventario\Exceptions\ActaInmutable;
use App\Modules\Inventario\Exceptions\RecepcionRechazada;
use App\Modules\Inventario\Livewire\ActasDeRecepcion as PantallaActas;
use App\Modules\Inventario\Livewire\RecibirMercancia;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\Proveedor;
use App\Modules\Inventario\Models\Recepcion;
use App\Modules\Inventario\Models\RecepcionItem;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * La recepción técnica (HU-04.3, Res. 1403 de 2007).
 */

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create();
    $this->vendedor->assignRole(RolBase::Vendedor->value);

    $this->proveedor = Proveedor::factory()->autorizado()->create(['nombre' => 'Distribuidora Caquetá']);
    // Nombres fijos: la factory los sortea, y uno sorteado como «Pañales…» confundiría la búsqueda.
    $this->losartan = Producto::factory()->medicamento()->create(['nombre' => 'LOSARTAN 50 MG']);
    $this->insulina = Producto::factory()->deMaestro(CatalogoMaestro::factory()->refrigerado()->create(['nombre_comercial' => 'INSULINA GLARGINA']))->create(['nombre' => 'INSULINA GLARGINA']);
    $this->panales = Producto::factory()->create(['nombre' => 'Pañales etapa 3']);
    $this->hoy = new DateTimeImmutable('2026-11-16 10:30:00');

    $this->linea = fn (array $cambios = []): LineaRecibida => new LineaRecibida(...[
        'productoId' => $this->losartan->id, 'numeroLote' => ' l2026a ', 'vencimiento' => '30/06/2027',
        'cantidad' => '24', 'costoUnitario' => '1850,50', 'empaqueBueno' => true, 'temperatura' => null, ...$cambios,
    ]);

    $this->facturas = 0;
    $this->recibir = fn (?array $lineas = null, array $cambios = []): Recepcion => app(RegistrarRecepcion::class)->handle(new RecepcionDeMercancia(...[
        'proveedorId' => $this->proveedor->id, 'numeroFactura' => ' FV-'.(1001 + $this->facturas++).' ', 'lineas' => $lineas ?? [($this->linea)()],
        'recibidoPor' => $this->vendedor->id, 'hoy' => $this->hoy, ...$cambios,
    ]));
});

it('deja el acta y el lote aceptado entra al inventario con su movimiento', function () {
    $acta = ($this->recibir)();

    $item = $acta->items->sole();
    $lote = Lote::sole();

    expect($acta->numero_factura)->toBe('FV-1001')
        ->and($acta->recibido_por)->toBe($this->vendedor->id)
        ->and($acta->correlation_id)->not->toBeEmpty()
        ->and($item->resultado)->toBe(ResultadoRecepcion::Aceptado)
        ->and($item->lote_id)->toBe($lote->id)
        ->and($item->numero_lote)->toBe('L2026A')
        ->and($item->costo_unitario)->toBe('1850.50')
        ->and($item->empaque_bueno)->toBeTrue()
        ->and($item->registro_vigente)->toBeTrue()
        ->and($item->producto_nombre)->toBe($this->losartan->maestro->nombre_comercial)
        ->and($item->registro_sanitario)->toBe($this->losartan->maestro->registro_sanitario)
        ->and($item->registro_estado)->toBe('Vigente')
        ->and($item->requeria_frio)->toBeFalse()
        ->and($item->temperatura_llegada)->toBeNull()
        ->and($item->motivo_rechazo)->toBeNull()
        ->and($lote->cantidad_actual)->toBe(24)
        ->and($lote->proveedor_id)->toBe($this->proveedor->id)
        ->and(MovimientoInventario::sole()->documento_id)->toBe('FV-1001');
});

it('un vencimiento con solo mes y año entra con el último día del mes, y el acta lo dice', function () {
    $item = ($this->recibir)([($this->linea)(['vencimiento' => '02/2028'])])->items->sole();

    expect($item->fecha_vencimiento->format('Y-m-d'))->toBe('2028-02-29')
        ->and($item->vencimiento_solo_mes)->toBeTrue()
        ->and(Lote::sole()->fecha_vencimiento->format('Y-m-d'))->toBe('2028-02-29');
});

it('un lote con el empaque averiado queda rechazado en el acta y no entra; los demás de la factura sí', function () {
    $acta = ($this->recibir)([
        ($this->linea)(['empaqueBueno' => false]),
        ($this->linea)(['productoId' => $this->panales->id, 'numeroLote' => 'P1', 'vencimiento' => '12/2027']),
    ]);

    [$averiado, $bueno] = $acta->items->sortBy('id')->values()->all();

    expect($averiado->resultado)->toBe(ResultadoRecepcion::Rechazado)
        ->and($averiado->lote_id)->toBeNull()
        ->and($averiado->motivo_rechazo)->toBe('Empaque averiado')
        ->and($bueno->resultado)->toBe(ResultadoRecepcion::Aceptado)
        ->and(Lote::sole()->producto_id)->toBe($this->panales->id);
});

it('cadena de frío: exige la temperatura, acepta de 2 a 8 °C y rechaza fuera de ese rango', function () {
    expect(fn () => ($this->recibir)([($this->linea)(['productoId' => $this->insulina->id])]))
        ->toThrow(RecepcionRechazada::class, 'cadena de frío');
    expect(Recepcion::count())->toBe(0);

    $resultados = collect(['2', '8', '4,5', '1,9', '8.1', '-1'])->mapWithKeys(fn (string $t) => [$t => ($this->recibir)([($this->linea)(['productoId' => $this->insulina->id, 'temperatura' => $t])])->items->sole()]);

    expect($resultados->map(fn ($i) => $i->resultado)->all())->toBe([
        '2' => ResultadoRecepcion::Aceptado, '8' => ResultadoRecepcion::Aceptado, '4,5' => ResultadoRecepcion::Aceptado,
        '1,9' => ResultadoRecepcion::Rechazado, '8.1' => ResultadoRecepcion::Rechazado, '-1' => ResultadoRecepcion::Rechazado,
    ])
        ->and($resultados['8.1']->motivo_rechazo)->toBe('Llegó a 8,1 °C: la cadena de frío exige entre 2 y 8 °C')
        ->and($resultados['4,5']->temperatura_llegada)->toBe('4.5');
});

it('un medicamento con el registro INVIMA no vigente se rechaza con constancia; el último día de vigencia todavía recibe', function () {
    $cancelado = Producto::factory()->deMaestro(CatalogoMaestro::factory()->create(['estado_registro' => 'Cancelado']))->create();
    $vencido = Producto::factory()->deMaestro(CatalogoMaestro::factory()->create(['vence_registro' => '2026-11-15']))->create();
    $venceHoy = Producto::factory()->deMaestro(CatalogoMaestro::factory()->create(['vence_registro' => '2026-11-16']))->create();

    $items = ($this->recibir)([
        ($this->linea)(['productoId' => $cancelado->id]),
        ($this->linea)(['productoId' => $vencido->id]),
        ($this->linea)(['productoId' => $venceHoy->id]),
    ])->items->sortBy('id')->values();

    expect($items->pluck('resultado')->all())->toBe([ResultadoRecepcion::Rechazado, ResultadoRecepcion::Rechazado, ResultadoRecepcion::Aceptado])
        ->and($items[0]->motivo_rechazo)->toBe('Registro INVIMA no vigente')
        ->and($items[0]->registro_vigente)->toBeFalse()
        ->and($items[2]->registro_vigente)->toBeTrue();
});

it('lo que no alcanza la vida útil se rechaza con constancia: 30 días a un medicamento, hasta la víspera lo demás (R12)', function () {
    $items = ($this->recibir)([
        ($this->linea)(['vencimiento' => '15/12/2026']),
        ($this->linea)(['numeroLote' => 'L2', 'vencimiento' => '16/12/2026']),
        ($this->linea)(['productoId' => $this->panales->id, 'vencimiento' => '17/11/2026']),
    ])->items->sortBy('id')->values();

    expect($items->pluck('resultado')->all())->toBe([ResultadoRecepcion::Rechazado, ResultadoRecepcion::Aceptado, ResultadoRecepcion::Aceptado])
        ->and($items[0]->motivo_rechazo)->toBe('Vence el 15/12/2026: no alcanza la vida útil mínima (se recibe lo que vence el 16/12/2026 o después)');
});

it('si hay varios motivos, el acta los dice todos', function () {
    $item = ($this->recibir)([($this->linea)(['productoId' => $this->insulina->id, 'temperatura' => '12', 'empaqueBueno' => false])])->items->sole();

    expect($item->motivo_rechazo)->toBe('Empaque averiado; Llegó a 12 °C: la cadena de frío exige entre 2 y 8 °C');
});

it('no recibe de un proveedor sin autorizar, ni sin factura, ni sin lotes: no guarda nada', function () {
    $sinAutorizar = Proveedor::factory()->create();

    expect(fn () => ($this->recibir)(cambios: ['proveedorId' => $sinAutorizar->id]))->toThrow(RecepcionRechazada::class, 'proveedor autorizado')
        ->and(fn () => ($this->recibir)(cambios: ['proveedorId' => null]))->toThrow(RecepcionRechazada::class, 'proveedor autorizado')
        ->and(fn () => ($this->recibir)(cambios: ['numeroFactura' => '  ']))->toThrow(RecepcionRechazada::class, 'factura')
        ->and(fn () => ($this->recibir)(lineas: []))->toThrow(RecepcionRechazada::class, 'al menos un lote');

    expect(Recepcion::count())->toBe(0)->and(Lote::count())->toBe(0);
});

it('un dato mal escrito, o un producto que no se recibe por aquí, no guarda nada y dice cuál lote y qué campo', function (array $cambios, string $campo) {
    // Productos con nombre: el dataset se arma antes de que existan.
    $productos = [
        'insulina' => fn () => $this->insulina->id,
        'porClasificar' => fn () => Producto::factory()->deMaestro(CatalogoMaestro::factory()->porClasificar()->create())->create()->id,
        'controlEspecial' => fn () => Producto::factory()->medicamento(CondicionVenta::ControlEspecial)->create()->id,
        'ajeno' => fn () => Producto::factory()->deDrogueria(Drogueria::factory()->create())->create()->id,
    ];
    if (is_string($cambios['productoId'] ?? null)) {
        $cambios['productoId'] = $productos[$cambios['productoId']]();
    }

    try {
        ($this->recibir)([($this->linea)(), ($this->linea)($cambios)]);
        $this->fail('Debió rechazarse.');
    } catch (RecepcionRechazada $rechazo) {
        expect($rechazo->linea)->toBe(1)->and($rechazo->campo)->toBe($campo);
    }

    expect(Recepcion::count())->toBe(0)->and(Lote::count())->toBe(0)->and(RecepcionItem::count())->toBe(0);
})->with([
    'sin producto' => [['productoId' => null], 'productoId'],
    'producto que no existe' => [['productoId' => 999_999], 'productoId'],
    'sin lote' => [['numeroLote' => '  '], 'numeroLote'],
    'fecha que no existe' => [['vencimiento' => '31/02/2027'], 'vencimiento'],
    'cantidad cero' => [['cantidad' => '0'], 'cantidad'],
    'cantidad con decimales' => [['cantidad' => '2.5'], 'cantidad'],
    'costo con puntos de miles' => [['costoUnitario' => '1.850'], 'costoUnitario'],
    'empaque sin revisar' => [['empaqueBueno' => null], 'empaqueBueno'],
    'temperatura que no es número' => [['productoId' => 'insulina', 'temperatura' => 'fría'], 'temperatura'],
    'nevera sin temperatura' => [['productoId' => 'insulina'], 'temperatura'],
    'año mal escrito' => [['vencimiento' => '30/06/2207'], 'vencimiento'],
    'el mismo lote dos veces' => [['numeroLote' => 'l2026a'], 'numeroLote'],
    'producto por clasificar' => [['productoId' => 'porClasificar'], 'productoId'],
    'control especial' => [['productoId' => 'controlEspecial'], 'productoId'],
    'producto de otra droguería' => [['productoId' => 'ajeno'], 'productoId'],
]);

it('reciben el vendedor y el regente; ni un domiciliario, ni una cuenta desactivada', function () {
    $regente = User::factory()->deDrogueria($this->drogueria)->create();
    PersonalSanitario::factory()->for($regente, 'usuario')->create();
    $regente->assignRole(RolBase::DirectorTecnico->value);
    $domiciliario = User::factory()->deDrogueria($this->drogueria)->create();
    $domiciliario->assignRole(RolBase::Domiciliario->value);

    expect(($this->recibir)(cambios: ['recibidoPor' => $regente->id])->exists)->toBeTrue()
        ->and(fn () => ($this->recibir)(cambios: ['recibidoPor' => $domiciliario->id]))->toThrow(AuthorizationException::class);

    $this->vendedor->forceFill(['activo' => false])->save();
    expect(fn () => ($this->recibir)())->toThrow(AuthorizationException::class);
});

it('todo o nada: si un lote falla al guardarse, no queda el acta ni los otros lotes', function () {
    $insertos = 0;
    DB::beforeExecuting(function (string $sql) use (&$insertos) {
        if (str_starts_with($sql, 'insert into `lotes`') && ++$insertos === 2) {
            DB::statement('select * from tabla_que_no_existe');
        }
    });

    expect(fn () => ($this->recibir)([($this->linea)(), ($this->linea)(['numeroLote' => 'OTRO'])]))->toThrow(QueryException::class);
    expect(Recepcion::count())->toBe(0)->and(Lote::count())->toBe(0)->and(MovimientoInventario::count())->toBe(0);
});

it('el acta es inmutable: ni el modelo ni la base dejan cambiarla o borrarla', function () {
    $acta = ($this->recibir)();
    $item = $acta->items->sole();

    expect(fn () => $acta->forceFill(['numero_factura' => 'OTRA'])->save())->toThrow(ActaInmutable::class)
        ->and(fn () => $item->delete())->toThrow(ActaInmutable::class)
        ->and(fn () => DB::table('recepciones')->where('id', $acta->id)->update(['numero_factura' => 'OTRA']))->toThrow(QueryException::class, 'inmutable')
        ->and(fn () => DB::table('recepcion_items')->where('id', $item->id)->delete())->toThrow(QueryException::class, 'inmutable');
});

it('la base no admite un aceptado sin lote ni un rechazado sin motivo', function () {
    $acta = ($this->recibir)();
    $fila = collect(DB::table('recepcion_items')->first())->except('id')->all();

    expect(fn () => DB::table('recepcion_items')->insert([...$fila, 'lote_id' => null]))->toThrow(QueryException::class, 'recepcion_items_resultado_coherente')
        ->and(fn () => DB::table('recepcion_items')->insert([...$fila, 'lote_id' => null, 'resultado' => 'rechazado']))->toThrow(QueryException::class, 'recepcion_items_resultado_coherente');
});

// --- Las preguntas nuevas a Catalogo ---------------------------------------------

it('Catalogo da el registro sanitario: el del maestro para un medicamento, ninguno y vigente para lo que no tiene maestro, nada para lo ajeno', function () {
    $catalogo = app(ConsultaCatalogo::class);
    $cancelado = Producto::factory()->deMaestro(CatalogoMaestro::factory()->create(['estado_registro' => 'Cancelado', 'registro_sanitario' => 'INVIMA 2019M-0001']))->create();
    $ajeno = Producto::factory()->deDrogueria(Drogueria::factory()->create())->create();

    expect($catalogo->registroSanitario($this->losartan->id, $this->hoy)->vigente)->toBeTrue()
        ->and($catalogo->registroSanitario($cancelado->id, $this->hoy))->toEqual(new RegistroDelProducto('INVIMA 2019M-0001', 'Cancelado', $cancelado->maestro->vence_registro->format('Y-m-d'), false))
        ->and($catalogo->registroSanitario($this->panales->id, $this->hoy))->toEqual(new RegistroDelProducto(null, null, null, true))
        ->and($catalogo->registroSanitario($ajeno->id, $this->hoy))->toBeNull()
        ->and($catalogo->registroSanitario(999_999, $this->hoy))->toBeNull();
});

it('Catalogo busca productos de la droguería por su nombre, el nombre del maestro o el CUM', function () {
    $catalogo = app(ConsultaCatalogo::class);
    $cum = $this->insulina->maestro->cum;
    Producto::factory()->deDrogueria(Drogueria::factory()->create())->create(['nombre' => 'Pañales etapa 3 ajenos']);
    tap(Producto::factory()->create(['nombre' => 'Pañales borrados']))->delete();

    expect($catalogo->buscar('%%'))->toBe([])->and($catalogo->buscar('__'))->toBe([])
        ->and(array_map(fn ($p) => $p->nombre, $catalogo->buscar('pañales')))->toBe(['Pañales etapa 3'])
        ->and(array_map(fn ($p) => $p->id, $catalogo->buscar('glargina')))->toBe([$this->insulina->id])
        ->and(array_map(fn ($p) => $p->id, $catalogo->buscar(substr($cum, 0, 6))))->toBe([$this->insulina->id])
        ->and($catalogo->buscar('p'))->toBe([]);
});

// --- La pantalla -----------------------------------------------------------------

it('desde la pantalla: elige proveedor, busca el producto, pide la temperatura si es de nevera y muestra el acta', function () {
    Proveedor::factory()->create(['nombre' => 'Proveedor sin autorizar']);

    Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        ->assertSee('Distribuidora Caquetá')->assertDontSee('Proveedor sin autorizar')
        ->set('proveedorId', $this->proveedor->id)
        ->set('numeroFactura', 'FV-77')
        ->set('lineas.0.buscar', 'glargina')
        ->assertSee('INSULINA GLARGINA')
        ->call('elegirProducto', 0, $this->insulina->id)
        ->assertSee('Temperatura de llegada')
        ->set('lineas.0.numeroLote', 'IG-1')
        ->set('lineas.0.vencimiento', '06/2027')
        ->set('lineas.0.cantidad', '5')
        ->set('lineas.0.costoUnitario', '61000')
        ->set('lineas.0.empaque', 'bueno')
        ->set('lineas.0.temperatura', '9')
        ->call('registrar')
        ->assertHasNoErrors()
        ->assertSee('Acta de recepción')
        ->assertSee('Rechazado')
        ->assertSee('Llegó a 9 °C');

    expect(Lote::count())->toBe(0)->and(RecepcionItem::sole()->resultado)->toBe(ResultadoRecepcion::Rechazado);
});

it('desde la pantalla: el error de un dato queda en su lote y su campo', function () {
    Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        ->set(['proveedorId' => $this->proveedor->id, 'numeroFactura' => 'FV-1'])
        ->call('elegirProducto', 0, $this->panales->id)
        ->set(['lineas.0.numeroLote' => 'P1', 'lineas.0.vencimiento' => '31/02/2027', 'lineas.0.cantidad' => '3', 'lineas.0.costoUnitario' => '100', 'lineas.0.empaque' => 'bueno'])
        ->call('registrar')
        ->assertHasErrors(['lineas.0.vencimiento'])
        ->assertSeeHtml('id="lineas-0-vencimiento-error"');

    expect(Recepcion::count())->toBe(0);
});

it('la recepción la abre quien recibe; el domiciliario recibe 403', function () {
    $domiciliario = User::factory()->deDrogueria($this->drogueria)->create();
    $domiciliario->assignRole(RolBase::Domiciliario->value);

    $this->actingAs($this->vendedor)->get('/panel/inventario/recibir')->assertOk()->assertSee('Registrar la recepción');
    $this->actingAs($domiciliario)->get('/panel/inventario/recibir')->assertForbidden();
});

// --- Lo que encontró la revisión -------------------------------------------------

it('la misma recepción enviada dos veces (respuesta perdida y reintento) no duplica el inventario', function () {
    $primera = ($this->recibir)(cambios: ['claveIdempotencia' => 'c0ffee00-0000-4000-8000-000000000001', 'numeroFactura' => 'FV-9']);
    $segunda = ($this->recibir)(cambios: ['claveIdempotencia' => 'c0ffee00-0000-4000-8000-000000000001', 'numeroFactura' => 'FV-9']);

    expect($segunda->id)->toBe($primera->id)
        ->and(Recepcion::count())->toBe(1)
        ->and(Lote::sole()->cantidad_actual)->toBe(24);
});

it('una factura que ya tiene acta pide confirmar que es otra entrega; confirmada, se registra', function () {
    ($this->recibir)(cambios: ['numeroFactura' => 'FV-7']);

    expect(fn () => ($this->recibir)([($this->linea)(['numeroLote' => 'OTRO'])], ['numeroFactura' => 'FV-7']))
        ->toThrow(RecepcionRechazada::class, 'ya se recibió');
    expect(Recepcion::count())->toBe(1);

    ($this->recibir)([($this->linea)(['numeroLote' => 'OTRO'])], ['numeroFactura' => 'FV-7', 'esOtraEntregaDeLaFactura' => true]);
    expect(Recepcion::count())->toBe(2);
});

it('la temperatura de un producto que no es de nevera no se guarda: nadie la midió', function () {
    $item = ($this->recibir)([($this->linea)(['temperatura' => '25'])])->items->sole();

    expect($item->temperatura_llegada)->toBeNull()->and($item->resultado)->toBe(ResultadoRecepcion::Aceptado);
});

it('si el regente revoca al proveedor en medio de la recepción, no queda nada y se dice por qué', function () {
    DB::beforeExecuting(function (string $sql) {
        static $hecho = false;
        if (! $hecho && str_starts_with($sql, 'insert into `recepciones`')) {
            $hecho = true;
            DB::table('proveedores')->where('id', $this->proveedor->id)->update(['autorizado_at' => null, 'autorizado_por' => null, 'autorizacion_soporte' => null, 'autorizacion_vence' => null]);
        }
    });

    expect(fn () => ($this->recibir)())->toThrow(RecepcionRechazada::class, 'no está autorizado');
    expect(Recepcion::count())->toBe(0)->and(Lote::count())->toBe(0);
});

it('el administrador también recibe (criterio 5)', function () {
    $administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $administrador->assignRole(RolBase::Administrador->value);

    expect(($this->recibir)(cambios: ['recibidoPor' => $administrador->id])->recibido_por)->toBe($administrador->id);
});

it('la base no admite un aceptado con el empaque averiado o el registro no vigente', function () {
    ($this->recibir)();
    $fila = collect(DB::table('recepcion_items')->first())->except('id')->all();

    expect(fn () => DB::table('recepcion_items')->insert([...$fila, 'empaque_bueno' => false]))->toThrow(QueryException::class, 'recepcion_items_aceptado_revisado')
        ->and(fn () => DB::table('recepcion_items')->insert([...$fila, 'registro_vigente' => false]))->toThrow(QueryException::class, 'recepcion_items_aceptado_revisado');
});

it('desde la pantalla: al cambiar de producto se borra la temperatura anotada', function () {
    Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        ->call('elegirProducto', 0, $this->insulina->id)
        ->set('lineas.0.temperatura', '25')
        ->call('cambiarProducto', 0)
        ->assertSet('lineas.0.temperatura', '')
        ->set('lineas.0.temperatura', '25')
        ->call('elegirProducto', 0, $this->losartan->id)
        ->assertSet('lineas.0.temperatura', '');
});

it('desde la pantalla: quitar un lote borra los errores, que eran de otra posición', function () {
    Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        ->call('agregarLinea')
        ->set(['proveedorId' => $this->proveedor->id, 'numeroFactura' => 'FV-1'])
        ->call('registrar')
        ->assertHasErrors(['lineas.0.productoId'])
        ->call('quitarLinea', 0)
        ->assertHasNoErrors();
});

it('desde la pantalla: el error de un campo que no se ve sale en el resumen de arriba', function () {
    Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        ->set(['proveedorId' => $this->proveedor->id, 'numeroFactura' => 'FV-1'])
        ->call('elegirProducto', 0, $this->panales->id)
        ->set(['lineas.0.numeroLote' => 'P1', 'lineas.0.vencimiento' => '12/2027', 'lineas.0.cantidad' => '3', 'lineas.0.costoUnitario' => '100'])
        ->call('registrar')
        ->assertHasErrors(['lineas.0.empaqueBueno'])
        ->assertSee('No se registró nada. Corrija esto:')
        ->assertSee('Revise el empaque y marque cómo llegó.');
});

it('desde la pantalla: un dato manipulado desde el navegador da un error del formulario, no del servidor', function () {
    Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        ->set(['proveedorId' => 'abc', 'numeroFactura' => 'FV-1'])
        ->set('lineas.0.numeroLote', ['no', 'es', 'texto'])
        ->set('lineas.0.productoId', 'abc')
        ->call('registrar')
        ->assertHasErrors(['proveedorId']);

    expect(Recepcion::count())->toBe(0);
});

it('desde la pantalla: enviar dos veces el mismo formulario no duplica', function () {
    $pantalla = Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class);
    $clave = $pantalla->get('clave');

    ($this->recibir)(cambios: ['claveIdempotencia' => $clave, 'numeroFactura' => 'FV-55']);
    $pantalla->set(['proveedorId' => $this->proveedor->id, 'numeroFactura' => 'FV-55'])
        ->call('elegirProducto', 0, $this->losartan->id)
        ->set(['lineas.0.numeroLote' => 'L2026A', 'lineas.0.vencimiento' => '30/06/2027', 'lineas.0.cantidad' => '24', 'lineas.0.costoUnitario' => '1850,50', 'lineas.0.empaque' => 'bueno'])
        ->call('registrar')
        ->assertHasNoErrors()
        ->assertSee('Acta de recepción');

    expect(Recepcion::count())->toBe(1)->and(Lote::count())->toBe(1)
        ->and($pantalla->get('clave'))->not->toBe($clave);
});

it('las actas se consultan después, filtradas por proveedor, con lo que entró y lo rechazado', function () {
    $otro = Proveedor::factory()->autorizado()->create(['nombre' => 'Copidrogas']);
    $acta = ($this->recibir)([($this->linea)(), ($this->linea)(['numeroLote' => 'L9', 'empaqueBueno' => false])]);
    ($this->recibir)(cambios: ['proveedorId' => $otro->id]);

    Livewire::actingAs($this->vendedor)->test(PantallaActas::class)
        ->assertSee('#'.$acta->id)
        ->set('proveedor', (string) $this->proveedor->id)
        ->assertSee('1 rechazados')->assertDontSee('Copidrogas</td>', false)
        ->call('ver', $acta->id)
        ->assertSee('Acta de recepción #'.$acta->id)
        ->assertSee('Empaque averiado');
});

it('el acta muestra lo que se guardó, aunque después cambie el catálogo', function () {
    $acta = ($this->recibir)();
    $this->losartan->maestro->update(['nombre_comercial' => 'NOMBRE NUEVO DEL INVIMA']);

    Livewire::actingAs($this->vendedor)->test(PantallaActas::class, ['acta' => (string) $acta->id])
        ->assertSee($acta->items->sole()->producto_nombre)
        ->assertDontSee('NOMBRE NUEVO DEL INVIMA');
});

it('las actas las ve quien ve el inventario; el domiciliario recibe 403', function () {
    $domiciliario = User::factory()->deDrogueria($this->drogueria)->create();
    $domiciliario->assignRole(RolBase::Domiciliario->value);

    $this->actingAs($this->vendedor)->get('/panel/inventario/actas')->assertOk();
    $this->actingAs($domiciliario)->get('/panel/inventario/actas')->assertForbidden();
});

// --- El lector de código de barras (HU-03.4) ----------------------------------------

function codigoDePrueba(string $doce = '770200102351'): string
{
    return $doce.Gtin::digitoDeControl($doce);
}

it('un código nuevo se asocia al registrar la recepción, con el producto del renglón; la segunda vez se reconoce solo', function () {
    $codigo = codigoDePrueba();

    ($this->recibir)([($this->linea)(['codigoDeBarras' => $codigo])]);

    $leido = app(CodigosDeBarras::class)->buscar($codigo);
    expect($leido->estado)->toBe(EstadoDeCodigo::Producto)->and($leido->producto->id)->toBe($this->losartan->id);
});

it('el código se asocia aunque el lote se rechace: la caja sigue siendo de ese producto', function () {
    ($this->recibir)([($this->linea)(['codigoDeBarras' => codigoDePrueba(), 'empaqueBueno' => false])]);

    expect(app(CodigosDeBarras::class)->buscar(codigoDePrueba())->producto->id)->toBe($this->losartan->id);
});

it('si el código ya es de otro producto, o está mal leído, no se registra nada y lo dice en ese lote', function () {
    app(CodigosDeBarras::class)->asociar(codigoDePrueba(), $this->panales->id, $this->vendedor->id);

    foreach ([codigoDePrueba() => 'ya es de «Pañales etapa 3»', '7702001023519' => 'no se leyó bien'] as $codigo => $mensaje) {
        try {
            ($this->recibir)([($this->linea)(['codigoDeBarras' => (string) $codigo])]);
            $this->fail('Debió rechazarse.');
        } catch (RecepcionRechazada $rechazo) {
            expect($rechazo->campo)->toBe('codigoDeBarras')->and($rechazo->linea)->toBe(0)->and($rechazo->getMessage())->toContain($mensaje);
        }
    }

    expect(Recepcion::count())->toBe(0);
});

it('si la recepción no se registra, el código tampoco queda asociado', function () {
    expect(fn () => ($this->recibir)([($this->linea)(['codigoDeBarras' => codigoDePrueba(), 'cantidad' => '0'])]))->toThrow(RecepcionRechazada::class);

    expect(app(CodigosDeBarras::class)->buscar(codigoDePrueba())->estado)->toBe(EstadoDeCodigo::Desconocido);
});

it('desde la pantalla: escanear un código nuevo y elegir el producto no asocia nada todavía; se asocia al registrar', function () {
    $codigo = codigoDePrueba();

    $pantalla = Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        ->set('lineas.0.buscar', $codigo)
        ->call('escanear', 0)
        ->assertSet('lineas.0.codigo', $codigo)
        ->assertSee('es nuevo')
        ->call('elegirProducto', 0, $this->losartan->id)
        ->assertDispatched('producto-elegido', linea: 0)
        ->assertSet('lineas.0.codigo', $codigo)
        ->assertSee('quedará asociado a');

    expect(app(CodigosDeBarras::class)->buscar($codigo)->estado)->toBe(EstadoDeCodigo::Desconocido);

    $pantalla->set(['proveedorId' => $this->proveedor->id, 'numeroFactura' => 'FV-C1', 'lineas.0.numeroLote' => 'L1', 'lineas.0.vencimiento' => '06/2027', 'lineas.0.cantidad' => '3', 'lineas.0.costoUnitario' => '100', 'lineas.0.empaque' => 'bueno'])
        ->call('registrar')
        ->assertHasNoErrors();

    Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        ->set('lineas.0.buscar', $codigo)
        ->call('escanear', 0)
        ->assertSet('lineas.0.productoId', $this->losartan->id)
        ->assertSee($this->losartan->maestro->nombre_comercial);
});

it('desde la pantalla: elegir mal, cambiar de producto y elegir bien asocia el código solo al que quedó', function () {
    $codigo = codigoDePrueba();

    Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        ->set('lineas.0.buscar', $codigo)->call('escanear', 0)
        ->call('elegirProducto', 0, $this->panales->id)
        ->call('cambiarProducto', 0)
        ->call('elegirProducto', 0, $this->losartan->id)
        ->set(['proveedorId' => $this->proveedor->id, 'numeroFactura' => 'FV-C2', 'lineas.0.numeroLote' => 'L1', 'lineas.0.vencimiento' => '06/2027', 'lineas.0.cantidad' => '3', 'lineas.0.costoUnitario' => '100', 'lineas.0.empaque' => 'bueno'])
        ->call('registrar')
        ->assertHasNoErrors();

    expect(app(CodigosDeBarras::class)->buscar($codigo)->producto->id)->toBe($this->losartan->id)
        ->and(DB::table('codigos_barras')->count())->toBe(1);
});

it('desde la pantalla: con un código pendiente, escanear una caja ya conocida suelta el pendiente y no lo asocia', function () {
    $conocido = codigoDePrueba('770700000001');
    app(CodigosDeBarras::class)->asociar($conocido, $this->panales->id, $this->vendedor->id);
    $nuevo = codigoDePrueba();

    Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        ->set('lineas.0.buscar', $nuevo)->call('escanear', 0)
        ->set('lineas.0.buscar', $conocido)->call('escanear', 0)
        ->assertSet('lineas.0.productoId', $this->panales->id)
        ->assertSet('lineas.0.codigo', '')
        ->set(['proveedorId' => $this->proveedor->id, 'numeroFactura' => 'FV-C3', 'lineas.0.numeroLote' => 'P1', 'lineas.0.vencimiento' => '12/2027', 'lineas.0.cantidad' => '3', 'lineas.0.costoUnitario' => '100', 'lineas.0.empaque' => 'bueno'])
        ->call('registrar')
        ->assertHasNoErrors();

    expect(app(CodigosDeBarras::class)->buscar($nuevo)->estado)->toBe(EstadoDeCodigo::Desconocido);
});

it('desde la pantalla: el código pendiente se puede descartar', function () {
    Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        ->set('lineas.0.buscar', codigoDePrueba())->call('escanear', 0)
        ->assertSee('No asociar este código')
        ->call('descartarCodigo', 0)
        ->assertSet('lineas.0.codigo', '')
        ->assertDontSee('es nuevo');
});

it('desde la pantalla: un nombre con Enter no hace nada; un código mal leído avisa junto al campo, sin el resumen de errores', function () {
    Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        ->set('lineas.0.buscar', 'losartan')
        ->call('escanear', 0)
        ->assertHasNoErrors()
        ->assertSet('lineas.0.buscar', 'losartan')
        ->set('lineas.0.buscar', '7702001023519')
        ->call('escanear', 0)
        ->assertHasNoErrors()
        ->assertSee('no se leyó bien')
        ->assertDontSee('No se registró nada')
        ->assertSet('lineas.0.buscar', '');
});

it('desde la pantalla: el Enter del lector nunca envía la recepción', function () {
    Livewire::actingAs($this->vendedor)->test(RecibirMercancia::class)
        // En el buscador, Enter lee el código; en cualquier otro campo de texto, no hace nada.
        ->assertSeeHtml('wire:keydown.enter.prevent="escanear(0)"')
        ->assertSeeHtml("x-on:keydown.enter=\"if (\$event.target.tagName === 'INPUT') \$event.preventDefault()\"");
});
