<?php

use App\Modules\Catalogo\Actions\AgregarPrincipioControlEspecial;
use App\Modules\Catalogo\Actions\ClasificarMedicamento;
use App\Modules\Catalogo\Actions\ImportarMaestroInvima;
use App\Modules\Catalogo\Actions\QuitarPrincipioControlEspecial;
use App\Modules\Catalogo\Consultas\AdvertenciaControlEspecial;
use App\Modules\Catalogo\Consultas\ColaPorClasificar;
use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Exceptions\ClasificacionRechazada;
use App\Modules\Catalogo\Livewire\ClasificarMedicamento as PantallaClasificar;
use App\Modules\Catalogo\Livewire\ColaPorClasificar as PantallaCola;
use App\Modules\Catalogo\Livewire\ListaControlEspecial as PantallaLista;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\PrincipioControlEspecial;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * El regente clasifica lo que llega del INVIMA (HU-03.2): condición de venta,
 * cadena de frío y precio máximo, con la lista de control especial que él
 * mismo mantiene. Solo el regente con registro vigente, y solo sobre los datos
 * que vio (bloqueo optimista).
 */

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->regente = User::factory()->deDrogueria($this->drogueria)->create();
    PersonalSanitario::factory()->for($this->regente, 'usuario')->create();
    $this->regente->assignRole(RolBase::DirectorTecnico->value);
    $this->regente->forceFill([
        'two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt('[]'),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create();
    $this->vendedor->assignRole(RolBase::Vendedor->value);

    $this->maestro = CatalogoMaestro::factory()->porClasificar()->create([
        'nombre_comercial' => 'MORFINA 10 MG/ML', 'principio_activo' => 'MORFINA SULFATO PENTAHIDRATO',
    ]);
    $this->clasificar = fn (CondicionVenta $condicion, bool $frio = false, ?string $precio = null, ?string $motivo = null, ?int $userId = null) => app(ClasificarMedicamento::class)
        ->handle($this->maestro->id, $this->maestro->fresh()->version, $condicion, $frio, $precio, $userId ?? $this->regente->id, $motivo);
    $this->enLista = fn (string $nombre) => app(AgregarPrincipioControlEspecial::class)->handle($nombre, $this->regente->id);
});

/** Una acción de Livewire por HTTP, como la manda el navegador: pasa por los middlewares persistentes. */
function accionLivewire(string $html, string $metodo, array $cambios = [])
{
    preg_match('/wire:snapshot="([^"]+)"/', $html, $snapshot);

    return test()->withHeaders(['X-Livewire' => '1'])->postJson(route('default-livewire.update'), ['components' => [[
        'snapshot' => html_entity_decode($snapshot[1], ENT_QUOTES),
        'updates' => $cambios,
        'calls' => [['path' => '', 'method' => $metodo, 'params' => []]],
    ]]]);
}

// --- La acción ---------------------------------------------------------------

it('clasificar deja la decisión del regente, quién y cuándo, y lo saca de por clasificar', function () {
    $maestro = ($this->clasificar)(CondicionVenta::BajoFormula, false, '12500');

    expect($maestro->fresh()->condicion_venta)->toBe(CondicionVenta::BajoFormula)
        ->and($maestro->fresh()->requiere_cadena_frio)->toBeFalse()
        ->and($maestro->fresh()->precio_maximo_regulado)->toBe('12500.00')
        ->and($maestro->fresh()->porClasificar())->toBeFalse()
        ->and($maestro->fresh()->clasificado_por)->toBe($this->regente->id)
        ->and($maestro->fresh()->version)->toBe(1);

    $registro = RegistroAuditoria::query()->where('accion', 'catalogo_maestro.clasificado')->sole();

    expect($registro->antes_json)->toEqual(['condicion_venta' => 'bajo_formula', 'requiere_cadena_frio' => true, 'precio_maximo_regulado' => null, 'clasificado' => false])
        ->and($registro->despues_json['clasificado'])->toBeTrue()
        ->and($registro->despues_json['requiere_cadena_frio'])->toBeFalse();
});

it('una vez clasificado, el motor ya lo puede vender (el contrato lo reporta clasificado)', function () {
    $producto = Producto::factory()->deMaestro($this->maestro)->create();
    expect(app(ConsultaCatalogo::class)->producto($producto->id)->clasificado)->toBeFalse();

    ($this->clasificar)(CondicionVenta::BajoFormula);

    expect(app(ConsultaCatalogo::class)->producto($producto->id)->clasificado)->toBeTrue();
});

it('solo guarda si la fila sigue en la versión que el regente vio', function () {
    $vista = $this->maestro->version;

    // Mientras tanto, la importación del INVIMA cambió la forma farmacéutica.
    CatalogoMaestro::query()->whereKey($this->maestro->id)->update(['forma_farmaceutica' => 'SOLUCION INYECTABLE', 'version' => $vista + 1]);

    expect(fn () => app(ClasificarMedicamento::class)->handle($this->maestro->id, $vista, CondicionVenta::BajoFormula, false, null, $this->regente->id))
        ->toThrow(ClasificacionRechazada::class, 'cambiaron mientras lo revisabas');

    expect($this->maestro->fresh()->porClasificar())->toBeTrue();
});

it('la importación del INVIMA sube la versión de lo que cambia', function () {
    $ruta = tempnam(sys_get_temp_dir(), 'cum');
    $columnas = 'expediente,producto,titular,registrosanitario,fechaexpedicion,fechavencimiento,estadoregistro,expedientecum,consecutivocum,cantidadcum,descripcioncomercial,estadocum,fechaactivo,fechainactivo,muestramedica,unidad,atc,descripcionatc,viaadministracion,concentracion,principioactivo,unidadmedida,cantidad,unidadreferencia,formafarmaceutica,nombrerol,tiporol,modalidad,IUM';
    [$expediente, $consecutivo] = explode('-', $this->maestro->cum);
    file_put_contents($ruta, $columnas."\n".implode(',', ['1', 'OTRO NOMBRE', 'X S.A.', 'INVIMA 1', '', '', 'Vigente', $expediente, $consecutivo, '1', 'CAJA', 'Activo', '', '', 'No', 'U', '', '', 'ORAL', 'A', 'MORFINA', 'mg', '10', '', 'TABLETA', 'X', 'FABRICANTE', 'F', ''])."\n");

    app(ImportarMaestroInvima::class)->handle($ruta, null);

    expect($this->maestro->fresh()->version)->toBe(1);
});

it('si el principio activo está en la lista de control especial, clasificarlo de otra forma exige un motivo', function () {
    ($this->enLista)('MORFINA');

    expect(fn () => ($this->clasificar)(CondicionVenta::BajoFormula))->toThrow(ClasificacionRechazada::class, 'MORFINA, que está en la lista');
    expect($this->maestro->fresh()->porClasificar())->toBeTrue();

    ($this->clasificar)(CondicionVenta::BajoFormula, motivo: 'Es una presentación sin el principio controlado');
    $registro = RegistroAuditoria::query()->where('accion', 'catalogo_maestro.clasificado')->sole();

    expect($registro->despues_json['motivo'])->toBe('Es una presentación sin el principio controlado')
        ->and($registro->despues_json['en_lista_control_especial'])->toBe(['MORFINA']);
});

it('marcarlo de control especial no pide motivo', function () {
    ($this->enLista)('MORFINA');

    ($this->clasificar)(CondicionVenta::ControlEspecial);

    expect($this->maestro->fresh()->condicion_venta)->toBe(CondicionVenta::ControlEspecial);
});

it('sacar de control especial algo que lo era exige motivo, aunque no esté en la lista y haya vuelto a por clasificar', function () {
    // Así lo deja la importación cuando cambia un dato clínico de algo de control especial.
    $this->maestro->forceFill(['condicion_venta' => CondicionVenta::ControlEspecial, 'requiere_cadena_frio' => true, 'clasificado_at' => null])->save();

    expect(fn () => ($this->clasificar)(CondicionVenta::VentaLibre))->toThrow(ClasificacionRechazada::class, 'estaba clasificado como de control especial');

    ($this->clasificar)(CondicionVenta::VentaLibre, motivo: 'Reformulado sin la sustancia');
    expect($this->maestro->fresh()->condicion_venta)->toBe(CondicionVenta::VentaLibre);
});

it('la acción exige el permiso a quien firma, no solo la pantalla', function () {
    expect(fn () => ($this->clasificar)(CondicionVenta::BajoFormula, userId: $this->vendedor->id))->toThrow(AuthorizationException::class);
    expect($this->maestro->fresh()->porClasificar())->toBeTrue();
});

it('el precio máximo se guarda como texto exacto, nunca como float', function (string $escrito, ?string $guardado) {
    ($this->clasificar)(CondicionVenta::BajoFormula, precio: $escrito);

    expect($this->maestro->fresh()->getRawOriginal('precio_maximo_regulado'))->toBe($guardado);
})->with([
    'entero' => ['12500', '12500.00'],
    'un decimal' => ['12500.5', '12500.50'],
    'coma decimal del teclado en español' => ['12500,50', '12500.50'],
    'menos de un peso' => ['0.50', '0.50'],
    'vacío: sin precio regulado' => ['', null],
    'el máximo que cabe' => ['9999999999.99', '9999999999.99'],
]);

it('rechaza un precio máximo que no es un valor en pesos', function (string $escrito) {
    expect(fn () => ($this->clasificar)(CondicionVenta::BajoFormula, precio: $escrito))->toThrow(ClasificacionRechazada::class, 'precio');
    expect($this->maestro->fresh()->porClasificar())->toBeTrue();
})->with(['0', '0.00', '-5', '12.500', '12,500', '1.234', 'doce mil', '99999999999']);

// --- La lista de control especial --------------------------------------------

it('agregar a la lista normaliza (mayúsculas, sin tildes), no duplica y queda en la bitácora', function () {
    ($this->enLista)('  morfína ');
    ($this->enLista)('MORFINA');

    expect(PrincipioControlEspecial::pluck('nombre')->all())->toBe(['MORFINA'])
        ->and(RegistroAuditoria::query()->where('accion', 'control_especial.principio_agregado')->count())->toBe(1);
});

it('aguanta el texto pegado de un PDF: espacios duros y tildes descompuestas', function () {
    ($this->enLista)("CLONAZEPAM\u{00A0}");
    ($this->enLista)("FENTANI\u{0301}LO");
    ($this->enLista)("\u{200B}KETAMINA\u{200B}");

    expect(PrincipioControlEspecial::orderBy('nombre')->pluck('nombre')->all())->toBe(['CLONAZEPAM', 'FENTANILO', 'KETAMINA'])
        ->and(app(AdvertenciaControlEspecial::class)->para('CLONAZEPAM'))->toBe(['CLONAZEPAM'])
        ->and(app(AdvertenciaControlEspecial::class)->para('FENTANILO CITRATO'))->toBe(['FENTANILO']);
});

it('la advertencia compara por palabra completa, también dentro de una combinación', function () {
    ($this->enLista)('MORFINA');
    ($this->enLista)('CODEINA');
    $advertencia = app(AdvertenciaControlEspecial::class);

    expect($advertencia->para('CODEÍNA FOSFATO + MORFINA'))->toBe(['CODEINA', 'MORFINA'])
        ->and($advertencia->para('HIDROMORFINA CLORHIDRATO'))->toBe([]);
});

it('la lista dice cuántos ya clasificados fuera de control especial contienen un principio nuevo', function () {
    ($this->clasificar)(CondicionVenta::BajoFormula);
    CatalogoMaestro::factory()->create(['principio_activo' => 'MORFINA', 'condicion_venta' => CondicionVenta::ControlEspecial]);
    CatalogoMaestro::factory()->create(['principio_activo' => 'HIDROMORFINA']);

    ($this->enLista)('MORFINA');

    expect(app(AdvertenciaControlEspecial::class)->clasificadosFueraDeControlQueLoContienen('MORFINA'))->toBe(1);

    $this->actingAs($this->regente)->get('/panel/maestro/control-especial')->assertOk()->assertSee('1 ya clasificado sin control especial');
});

it('quitar de la lista queda en la bitácora con el nombre que tenía', function () {
    $principio = ($this->enLista)('CLONAZEPAM');

    app(QuitarPrincipioControlEspecial::class)->handle($principio->id, $this->regente->id);

    expect(PrincipioControlEspecial::count())->toBe(0)
        ->and(RegistroAuditoria::query()->where('accion', 'control_especial.principio_quitado')->sole()->antes_json)->toBe(['nombre' => 'CLONAZEPAM']);
});

// --- La cola -------------------------------------------------------------------

it('la cola separa lo que la droguería ya activó, y busca por nombre, principio activo o CUM', function () {
    $activado = CatalogoMaestro::factory()->porClasificar()->create(['nombre_comercial' => 'ZZZ ACTIVADO', 'cum' => '111-1']);
    Producto::factory()->deMaestro($activado)->create();
    $deOtra = CatalogoMaestro::factory()->porClasificar()->create(['nombre_comercial' => 'YYY DE OTRA DROGUERIA']);
    Producto::factory()->deMaestro($deOtra)->deDrogueria(Drogueria::factory()->create())->create();
    CatalogoMaestro::factory()->create(['nombre_comercial' => 'AAA YA CLASIFICADO']);

    $cola = app(ColaPorClasificar::class);

    expect($cola->activados()->pluck('nombre_comercial')->all())->toBe(['ZZZ ACTIVADO'])
        ->and($cola->resto()->pluck('nombre_comercial')->all())->toBe(['MORFINA 10 MG/ML', 'YYY DE OTRA DROGUERIA'])
        ->and($cola->resto('sulfato')->pluck('id')->all())->toBe([$this->maestro->id])
        ->and($cola->activados('111-1')->pluck('id')->all())->toBe([$activado->id])
        ->and($cola->resto('AAA')->total())->toBe(0)
        ->and($cola->resto('AAA', soloPorClasificar: false)->total())->toBe(1)
        // Un % escrito por el regente es texto, no un comodín que traiga todo.
        ->and($cola->resto('%')->total())->toBe(0);
});

it('la cola marca lo que volvió a revisión siendo de control especial', function () {
    $this->maestro->forceFill(['condicion_venta' => CondicionVenta::ControlEspecial, 'clasificado_at' => null])->save();

    $this->actingAs($this->regente)->get('/panel/maestro')->assertOk()->assertSee('Era control especial');
});

// --- Las pantallas y quién entra ----------------------------------------------

it('el regente con registro vigente ve la cola, la ficha y la lista', function () {
    $this->actingAs($this->regente);

    $this->get('/panel/maestro')->assertOk()->assertSee('MORFINA 10 MG/ML')->assertSee('Por clasificar');
    $this->get('/panel/maestro/'.$this->maestro->id)->assertOk()->assertSee('MORFINA SULFATO PENTAHIDRATO')->assertSee('Tu clasificación');
    $this->get('/panel/maestro/control-especial')->assertOk()->assertSee('La lista está vacía');
});

it('un vendedor recibe 403 y el intento queda en la bitácora', function () {
    $this->actingAs($this->vendedor)->get('/panel/maestro')->assertForbidden();

    $registro = RegistroAuditoria::query()->where('accion', 'usuario.acceso_denegado')->sole();

    expect($registro->user_id)->toBe($this->vendedor->id)
        ->and($registro->despues_json)->toEqual(['permiso' => 'maestro.clasificar', 'ruta' => 'panel.maestro.cola']);
});

it('un regente con el registro sanitario vencido no clasifica (R09, RF02-04)', function () {
    $this->regente->registrosSanitarios()->update(['vigencia_hasta' => now()->subDay()->toDateString()]);

    $this->actingAs($this->regente->fresh())->get('/panel/maestro')->assertForbidden();
});

it('un administrador tampoco clasifica: es una decisión sanitaria', function () {
    $administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $administrador->assignRole(RolBase::Administrador->value);

    expect($administrador->can('maestro.clasificar'))->toBeFalse();
});

it('desde la ficha: guardar clasifica, vuelve a la cola y avisa si hay productos por encima del máximo', function () {
    Producto::factory()->deMaestro($this->maestro)->create(['precio' => '20000.00']);

    Livewire::actingAs($this->regente)->test(PantallaClasificar::class, ['maestro' => $this->maestro])
        ->set('condicion', 'bajo_formula')->set('cadenaFrio', 'no')->set('precioMaximo', '15000')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertRedirect(route('panel.maestro.cola'));

    expect($this->maestro->fresh()->porClasificar())->toBeFalse()
        ->and(session('aviso'))->toContain('un producto activo tiene el precio por encima del máximo');
});

it('desde la ficha: sin elegir no guarda, y la advertencia de control especial pide el motivo', function () {
    ($this->enLista)('MORFINA');

    Livewire::actingAs($this->regente)->test(PantallaClasificar::class, ['maestro' => $this->maestro])
        ->assertSee('está en la lista de control especial')
        ->call('guardar')->assertHasErrors(['condicion', 'cadenaFrio'])
        ->set('condicion', 'venta_libre')->set('cadenaFrio', 'no')
        ->call('guardar')->assertHasErrors(['motivo']);

    expect($this->maestro->fresh()->porClasificar())->toBeTrue();
});

it('desde la ficha: si los datos cambiaron mientras tanto, no guarda y muestra los nuevos', function () {
    $pantalla = Livewire::actingAs($this->regente)->test(PantallaClasificar::class, ['maestro' => $this->maestro]);
    CatalogoMaestro::query()->whereKey($this->maestro->id)->update(['forma_farmaceutica' => 'SOLUCION INYECTABLE', 'version' => 7]);

    $pantalla->set('condicion', 'venta_libre')->set('cadenaFrio', 'no')->call('guardar')
        ->assertHasErrors(['version'])
        ->assertSee('SOLUCION INYECTABLE')
        ->assertSet('version', 7);

    expect($this->maestro->fresh()->porClasificar())->toBeTrue();
});

it('la versión vista no se puede cambiar desde el navegador para saltarse el bloqueo', function () {
    expect(fn () => Livewire::actingAs($this->regente)->test(PantallaClasificar::class, ['maestro' => $this->maestro])->set('version', 99))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

it('un vendedor no puede montar ninguna de las tres pantallas', function (string $pantalla, array $parametros) {
    Livewire::actingAs($this->vendedor)->test($pantalla, $parametros === [] ? [] : ['maestro' => $this->maestro])->assertForbidden();
})->with([
    'la cola' => [PantallaCola::class, []],
    'la ficha' => [PantallaClasificar::class, ['maestro']],
    'la lista' => [PantallaLista::class, []],
]);

it('una acción de Livewire por HTTP también exige el registro vigente, no solo la carga de la página', function (bool $vencer) {
    $html = $this->actingAs($this->regente)->get('/panel/maestro/'.$this->maestro->id)->assertOk()->getContent();

    if ($vencer) {
        // El registro vigente se consulta en cada can(): no hace falta volver a cargar al usuario.
        $this->regente->registrosSanitarios()->update(['vigencia_hasta' => now()->subDay()->toDateString()]);
    }

    $respuesta = accionLivewire($html, 'guardar', ['condicion' => 'venta_libre', 'cadenaFrio' => 'no']);

    if ($vencer) {
        $respuesta->assertForbidden();
        expect($this->maestro->fresh()->porClasificar())->toBeTrue();
    } else {
        $respuesta->assertOk();
        expect($this->maestro->fresh()->condicion_venta)->toBe(CondicionVenta::VentaLibre);
    }
})->with(['con el registro vigente, guarda' => false, 'con el registro vencido, 403' => true]);

it('una acción de Livewire por HTTP también exige :dataset, como la ruta', function (Closure $cambiar) {
    $html = $this->actingAs($this->regente)->get('/panel/maestro/'.$this->maestro->id)->assertOk()->getContent();

    // El guard tiene esta misma instancia: el cambio se ve en la petición siguiente.
    $cambiar($this->regente);

    $respuesta = accionLivewire($html, 'guardar', ['condicion' => 'venta_libre', 'cadenaFrio' => 'no']);

    expect($respuesta->status())->not->toBe(200)
        ->and($this->maestro->fresh()->porClasificar())->toBeTrue();
})->with([
    'los dos pasos confirmados' => [fn (User $regente) => $regente->forceFill(['two_factor_confirmed_at' => null, 'two_factor_secret' => null])->save()],
    'la cuenta activa' => [fn (User $regente) => $regente->forceFill(['activo' => false])->save()],
]);
