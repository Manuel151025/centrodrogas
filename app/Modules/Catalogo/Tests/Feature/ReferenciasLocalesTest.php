<?php

use App\Modules\Catalogo\Actions\ActivarProductoDesdeMaestro;
use App\Modules\Catalogo\Actions\AgregarPrincipioControlEspecial;
use App\Modules\Catalogo\Actions\CrearReferenciaLocal;
use App\Modules\Catalogo\Actions\DescartarFusion;
use App\Modules\Catalogo\Actions\EditarReferenciaLocal;
use App\Modules\Catalogo\Actions\FusionarReferenciaLocal;
use App\Modules\Catalogo\Actions\ImportarMaestroInvima;
use App\Modules\Catalogo\Actions\RetirarProducto;
use App\Modules\Catalogo\Consultas\BuscarEnMaestro;
use App\Modules\Catalogo\Contracts\CodigosDeBarras;
use App\Modules\Catalogo\Contracts\ConsultaCatalogo;
use App\Modules\Catalogo\Data\DatosReferenciaLocal;
use App\Modules\Catalogo\Exceptions\ActivacionRechazada;
use App\Modules\Catalogo\Exceptions\ReferenciaLocalRechazada;
use App\Modules\Catalogo\Livewire\ActivarMedicamento;
use App\Modules\Catalogo\Livewire\AlertaAvisosInvima;
use App\Modules\Catalogo\Livewire\CrearReferenciaLocal as PantallaCrear;
use App\Modules\Catalogo\Livewire\ReferenciasLocales as PantallaLocales;
use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\CodigoBarras;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\DrogueriaActual;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * Referencias locales del maestro (HU-03.6, RF03-07): un medicamento que
 * todavía no está en el listado del INVIMA. Las crea el regente, las ve solo
 * su droguería, entran clasificadas, y cuando el INVIMA trae su CUM se
 * propone fusionarlas. Hoy es 19/11/2026.
 */

/** Un CSV mínimo del INVIMA con las presentaciones dadas (consecutivo => producto). */
function csvDelInvimaParaLocales(array $presentaciones): string
{
    $encabezado = 'expediente,producto,titular,registrosanitario,fechaexpedicion,fechavencimiento,estadoregistro,expedientecum,consecutivocum,cantidadcum,descripcioncomercial,estadocum,fechaactivo,fechainactivo,muestramedica,unidad,atc,descripcionatc,viaadministracion,concentracion,principioactivo,unidadmedida,cantidad,unidadreferencia,formafarmaceutica,nombrerol,tiporol,modalidad,IUM';
    $ruta = tempnam(sys_get_temp_dir(), 'cum');
    $archivo = fopen($ruta, 'w');
    fputcsv($archivo, explode(',', $encabezado), escape: '');
    foreach ($presentaciones as $consecutivo => $producto) {
        fputcsv($archivo, ['30011111', $producto, 'LABORATORIO NUEVO S.A.S', "INVIMA 2026M-00{$consecutivo}", '01/10/2026', '10/01/2031', 'Vigente', '30011111', (string) $consecutivo, '30',
            'CAJA X 30 TABLETAS', 'Activo', '01/10/2026', '', 'No', 'U', 'N02BE01', 'X', 'ORAL', 'A', 'ACETAMINOFEN', 'mg', '500', 'TABLETA', 'TABLETA',
            'LABORATORIO NUEVO S.A.S', 'FABRICANTE', 'FABRICAR Y VENDER', ''], escape: '');
    }
    fclose($archivo);

    return $ruta;
}

beforeEach(function () {
    $this->hoy = new DateTimeImmutable('2026-11-19 10:00');
    $this->travelTo($this->hoy);
    $this->drogueria = enDrogueria(Drogueria::factory()->create(['activa' => true]));
    (new RolesYPermisosSeeder)->run();

    $this->regente = User::factory()->deDrogueria($this->drogueria)->create();
    PersonalSanitario::factory()->for($this->regente, 'usuario')->create();
    $this->regente->assignRole(RolBase::DirectorTecnico->value);
    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);

    $this->datos = fn (array $cambios = []) => new DatosReferenciaLocal(...array_merge([
        'nombreComercial' => 'DOLORFIN 500 MG',
        'principioActivo' => 'ACETAMINOFEN',
        'concentracion' => '500 mg',
        'formaFarmaceutica' => 'TABLETA',
        'viaAdministracion' => 'ORAL',
        'presentacionComercial' => 'CAJA X 30 TABLETAS',
        'titular' => 'LABORATORIO NUEVO S.A.S',
        'registroSanitario' => 'invima 2026m-0099999',
        'venceRegistro' => '2031-01-10',
        'cumInvima' => '30011111-1',
        'condicion' => CondicionVenta::VentaLibre,
        'requiereCadenaFrio' => false,
        'precioMaximo' => null,
        'motivo' => null,
    ], $cambios));
    $this->crear = fn (array $cambios = [], ?User $quien = null) => app(CrearReferenciaLocal::class)->handle(($this->datos)($cambios), ($quien ?? $this->regente)->id, $this->hoy);
    $this->importar = fn (array $presentaciones) => app(ImportarMaestroInvima::class)->handle(csvDelInvimaParaLocales($presentaciones), null);
});

// --- Crear -------------------------------------------------------------------------

it('la crea el regente, de su droguería, ya clasificada y vigente; se busca y se activa como cualquiera', function () {
    $local = ($this->crear)();

    expect([$local->origen, $local->drogueria_id, $local->creado_por, $local->cum_invima])->toBe(['local', $this->drogueria->id, $this->regente->id, '30011111-1'])
        ->and($local->registro_sanitario)->toBe('INVIMA 2026M-0099999')
        ->and($local->porClasificar())->toBeFalse()
        ->and($local->condicion_venta)->toBe(CondicionVenta::VentaLibre)
        ->and($local->registroVigenteEn($this->hoy))->toBeTrue()
        ->and(str_starts_with($local->cum, 'LOCAL-'))->toBeTrue()
        ->and(app(BuscarEnMaestro::class)->buscar('dolorfin')->pluck('id')->all())->toContain($local->id)
        ->and(RegistroAuditoria::query()->where('accion', 'catalogo_maestro.local_creada')->sole()->modelo_id)->toBe((string) $local->id);

    $producto = app(ActivarProductoDesdeMaestro::class)->handle($local->id, '8500', $this->administrador->id);
    expect(app(ConsultaCatalogo::class)->registroSanitario($producto->id, $this->hoy)->vigente)->toBeTrue();
});

it('solo la ve la droguería que la creó; sin droguería, nadie', function () {
    $local = ($this->crear)();

    enDrogueria(Drogueria::factory()->create());
    expect(CatalogoMaestro::query()->find($local->id))->toBeNull()
        ->and(app(BuscarEnMaestro::class)->buscar('dolorfin'))->toBeEmpty();

    app()->forgetInstance(DrogueriaActual::class);
    expect(CatalogoMaestro::query()->find($local->id))->toBeNull();

    enDrogueria($this->drogueria);
    expect(CatalogoMaestro::query()->find($local->id))->not->toBeNull();
});

it('exige el registro sanitario vigente y los datos del empaque', function (array $cambios, string $campo, string $mensaje) {
    try {
        ($this->crear)($cambios);
        $this->fail('Tenía que rechazarla.');
    } catch (ReferenciaLocalRechazada $rechazo) {
        expect($rechazo->campo)->toBe($campo)->and($rechazo->getMessage())->toContain($mensaje);
    }
    expect(CatalogoMaestro::query()->where('origen', 'local')->count())->toBe(0);
})->with([
    'sin registro' => [['registroSanitario' => ' '], 'registro_sanitario', 'registro sanitario'],
    'registro vencido' => [['venceRegistro' => '2026-11-18'], 'vence_registro', 'ya venció'],
    'fecha inválida' => [['venceRegistro' => '2031-02-30'], 'vence_registro', 'vigente el registro'],
    'sin principio activo' => [['principioActivo' => ''], 'principio_activo', 'principio activo'],
    'sin presentación' => [['presentacionComercial' => 'x'], 'presentacion_comercial', 'presentación'],
    'CUM mal escrito' => [['cumInvima' => 'ABC'], 'cum_invima', 'expediente-consecutivo'],
    'precio máximo inválido' => [['precioMaximo' => 'mucho'], 'precio_maximo', 'precio máximo'],
]);

it('el CUM es la llave: no se repite el de una del INVIMA ni el de otra local; se guarda sin ceros a la izquierda', function () {
    CatalogoMaestro::factory()->create(['cum' => '30011111-1', 'nombre_comercial' => 'YA ESTÁ']);

    expect(fn () => ($this->crear)(['cumInvima' => '30011111-01']))->toThrow(ReferenciaLocalRechazada::class, 'Ya está en el maestro como «YA ESTÁ»');

    $local = ($this->crear)(['cumInvima' => '030011111-002']);
    expect($local->cum_invima)->toBe('30011111-2')
        ->and(fn () => ($this->crear)(['registroSanitario' => 'INVIMA 2026M-0099990', 'cumInvima' => '30011111-2']))->toThrow(ReferenciaLocalRechazada::class, 'Ya está en el maestro como «DOLORFIN 500 MG»');
});

it('un registro que ya está pide confirmar que es otra presentación (sin espacios ni «INVIMA» también cuenta)', function () {
    CatalogoMaestro::factory()->create(['cum' => '30011111-9', 'registro_sanitario' => 'INVIMA 2026M-0000001', 'nombre_comercial' => 'OTRA PRESENTACIÓN']);

    try {
        ($this->crear)(['registroSanitario' => 'invima2026m-0000001', 'cumInvima' => null]);
        $this->fail('Tenía que pedir confirmación.');
    } catch (ReferenciaLocalRechazada $rechazo) {
        expect($rechazo->pideConfirmacion)->toBeTrue()->and($rechazo->getMessage())->toContain('OTRA PRESENTACIÓN');
    }

    expect(($this->crear)(['registroSanitario' => '2026M-0000001', 'cumInvima' => null, 'otraPresentacionDelMismoRegistro' => true])->origen)->toBe('local');
});

it('con un principio de la lista de control especial, clasificarla de otra forma exige motivo', function () {
    app(AgregarPrincipioControlEspecial::class)->handle('ACETAMINOFEN', $this->regente->id);

    expect(fn () => ($this->crear)())->toThrow(ReferenciaLocalRechazada::class, 'lista de control especial');
    expect(($this->crear)(['motivo' => 'Presentación pediátrica, revisada'])->condicion_venta)->toBe(CondicionVenta::VentaLibre)
        ->and(($this->crear)(['registroSanitario' => 'INVIMA 2026M-0099998', 'cumInvima' => null, 'condicion' => CondicionVenta::ControlEspecial])->condicion_venta)->toBe(CondicionVenta::ControlEspecial);
});

it('la crea solo el regente', function () {
    expect(fn () => ($this->crear)(quien: $this->administrador))->toThrow(AuthorizationException::class);
    expect(CatalogoMaestro::query()->where('origen', 'local')->count())->toBe(0);
});

it('la base exige que una local tenga droguería y autor, y una del INVIMA ninguno', function () {
    $invima = CatalogoMaestro::factory()->create();

    expect(fn () => DB::table('catalogo_maestro')->where('id', $invima->id)->update(['drogueria_id' => $this->drogueria->id]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('catalogo_maestro')->where('id', $invima->id)->update(['origen' => 'local']))->toThrow(QueryException::class);
});

// --- La importación ------------------------------------------------------------------

it('la importación no la marca ausente y, cuando trae su CUM, propone fusionarla (una sola vez)', function () {
    $local = ($this->crear)();
    $sinCum = ($this->crear)(['registroSanitario' => 'INVIMA 2026M-0099997', 'cumInvima' => null, 'nombreComercial' => 'OTRA LOCAL']);

    $resultado = ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO', 2 => 'OTRO']);
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO', 2 => 'OTRO']);

    $invima = CatalogoMaestro::query()->where('cum', '30011111-1')->sole();
    expect($resultado->fusionesPropuestas)->toBe(1)
        ->and($local->fresh()->fusion_propuesta_con)->toBe($invima->id)
        ->and($local->fresh()->ausente_desde)->toBeNull()
        ->and($sinCum->fresh()->ausente_desde)->toBeNull()
        ->and($sinCum->fresh()->fusion_propuesta_con)->toBeNull()
        ->and(RegistroAuditoria::query()->where('accion', 'catalogo_maestro.fusion_propuesta')->count())->toBe(1);
});

it('con un maestro grande, la importación tampoco la marca ausente (no es del INVIMA)', function () {
    ($this->importar)(array_fill_keys(range(1, 30), 'PRESENTACION'));
    $local = ($this->crear)(['cumInvima' => null]);

    $resultado = ($this->importar)(array_fill_keys(range(1, 30), 'PRESENTACION'));

    expect($resultado->ausentes)->toBe(0)->and($local->fresh()->ausente_desde)->toBeNull();
});

// --- Fusionar ------------------------------------------------------------------------

it('al fusionar, su producto y sus códigos pasan a la del INVIMA, que toma la clasificación si estaba por clasificar', function () {
    $local = ($this->crear)(['condicion' => CondicionVenta::BajoFormula, 'requiereCadenaFrio' => true, 'precioMaximo' => '12000']);
    $producto = app(ActivarProductoDesdeMaestro::class)->handle($local->id, '9500', $this->administrador->id);
    $codigo = (new CodigoBarras)->forceFill(['codigo' => '07701234567897', 'catalogo_maestro_id' => $local->id, 'asociado_por' => $this->regente->id]);
    $codigo->save();
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);
    $invima = CatalogoMaestro::query()->where('cum', '30011111-1')->sole();

    app(FusionarReferenciaLocal::class)->handle($local->id, $this->regente->id);

    $invima->refresh();
    expect($producto->fresh()->catalogo_maestro_id)->toBe($invima->id)
        ->and($codigo->fresh()->catalogo_maestro_id)->toBe($invima->id)
        ->and([$invima->porClasificar(), $invima->condicion_venta, $invima->requiere_cadena_frio, $invima->precio_maximo_regulado])->toBe([false, CondicionVenta::BajoFormula, true, '12000.00'])
        ->and(CatalogoMaestro::withoutGlobalScope('visibles')->find($local->id)->fusionada_con)->toBe($invima->id)
        ->and(CatalogoMaestro::query()->find($local->id))->toBeNull()
        ->and(RegistroAuditoria::query()->where('accion', 'catalogo_maestro.local_fusionada')->sole()->despues_json['producto_movido'])->toBe($producto->id)
        ->and(RegistroAuditoria::query()->where('accion', 'producto.maestro_cambiado')->sole()->despues_json['catalogo_maestro_id'])->toBe($invima->id);

    $clasificado = RegistroAuditoria::query()->where('accion', 'catalogo_maestro.clasificado')->sole();
    expect([(int) $clasificado->modelo_id, $clasificado->antes_json['clasificado'], $clasificado->despues_json['condicion_venta']])->toBe([$invima->id, false, 'bajo_formula'])
        ->and(app(CodigosDeBarras::class)->buscar('7701234567897')->producto?->id)->toBe($producto->id);
});

it('si la del INVIMA ya estaba clasificada, se respeta, y lo publicado que no deje vender sale de la tienda', function () {
    $local = ($this->crear)();
    $producto = app(ActivarProductoDesdeMaestro::class)->handle($local->id, '9500', $this->administrador->id);
    $producto->forceFill(['publicado' => true])->save();
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);
    $invima = CatalogoMaestro::query()->where('cum', '30011111-1')->sole();
    $invima->forceFill(['condicion_venta' => CondicionVenta::ControlEspecial, 'requiere_cadena_frio' => false, 'clasificado_at' => now()])->save();

    app(FusionarReferenciaLocal::class)->handle($local->id, $this->regente->id);

    expect($invima->fresh()->condicion_venta)->toBe(CondicionVenta::ControlEspecial)
        ->and($producto->fresh()->publicado)->toBeFalse();
});

it('no fusiona si la droguería ya tiene un producto con la del INVIMA', function () {
    $local = ($this->crear)();
    app(ActivarProductoDesdeMaestro::class)->handle($local->id, '9500', $this->administrador->id);
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);
    $invima = CatalogoMaestro::query()->where('cum', '30011111-1')->sole();
    $invima->forceFill(['condicion_venta' => CondicionVenta::VentaLibre, 'requiere_cadena_frio' => false, 'clasificado_at' => now()])->save();
    app(ActivarProductoDesdeMaestro::class)->handle($invima->id, '9900', $this->administrador->id);

    expect(fn () => app(FusionarReferenciaLocal::class)->handle($local->id, $this->regente->id))->toThrow(ReferenciaLocalRechazada::class, 'Retire del catálogo el producto de la referencia local');
    expect($local->fresh()->fusionada_con)->toBeNull();

    // Retirado el de la local (sin unidades), se fusiona: el retirado se queda con la local, como historia.
    $deLaLocal = Producto::query()->where('catalogo_maestro_id', $local->id)->sole();
    app(RetirarProducto::class)->handle($deLaLocal->id, $deLaLocal->version, $this->administrador->id, $this->hoy);
    $resultado = app(FusionarReferenciaLocal::class)->handle($local->id, $this->regente->id);

    expect($resultado->productoMovido)->toBeNull()
        ->and(Producto::withTrashed()->find($deLaLocal->id)->catalogo_maestro_id)->toBe($local->id)
        ->and(CatalogoMaestro::withoutGlobalScope('visibles')->find($local->id)->fusionada_con)->toBe($invima->id);
    // Lo que le quede al retirado sigue con su nombre y su regla en «fuera de la venta».
    expect(app(ConsultaCatalogo::class)->retirados()[$deLaLocal->id]->nombre)->toBe('DOLORFIN 500 MG')
        ->and(app(ConsultaCatalogo::class)->retirados()[$deLaLocal->id]->esControlEspecial)->toBeFalse();
});

it('si la del INVIMA ya estaba clasificada de otra forma, se respeta', function () {
    $local = ($this->crear)();   // venta libre
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);
    CatalogoMaestro::query()->where('cum', '30011111-1')->update(['condicion_venta' => 'bajo_formula', 'requiere_cadena_frio' => false, 'clasificado_at' => now()]);

    $resultado = app(FusionarReferenciaLocal::class)->handle($local->id, $this->regente->id);

    expect($resultado->clasificacion)->toBe('respetada')
        ->and($resultado->invima->fresh()->condicion_venta)->toBe(CondicionVenta::BajoFormula)
        ->and(RegistroAuditoria::query()->where('accion', 'catalogo_maestro.clasificado')->count())->toBe(0);
});

it('una local sin producto se fusiona aunque la del INVIMA ya tenga el suyo', function () {
    $local = ($this->crear)();
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);
    $invima = CatalogoMaestro::query()->where('cum', '30011111-1')->sole();
    $invima->forceFill(['condicion_venta' => CondicionVenta::VentaLibre, 'requiere_cadena_frio' => false, 'clasificado_at' => now()])->save();
    app(ActivarProductoDesdeMaestro::class)->handle($invima->id, '9900', $this->administrador->id);

    expect(app(FusionarReferenciaLocal::class)->handle($local->id, $this->regente->id)->invima->id)->toBe($invima->id);
});

it('si el principio activo del INVIMA es de control especial, la clasificación de la local no se copia: queda por clasificar', function () {
    app(AgregarPrincipioControlEspecial::class)->handle('CODEINA', $this->regente->id);
    $local = ($this->crear)();
    ($this->importar)([1 => 'ACETAMINOFEN CON CODEINA']);
    $invima = CatalogoMaestro::query()->where('cum', '30011111-1')->sole();
    $invima->forceFill(['principio_activo' => 'ACETAMINOFEN + CODEINA'])->save();

    $resultado = app(FusionarReferenciaLocal::class)->handle($local->id, $this->regente->id);

    expect($resultado->clasificacion)->toBe('pendiente')->and($invima->fresh()->porClasificar())->toBeTrue();
});

it('un producto de control especial no pasa en silencio a otra condición', function () {
    $local = ($this->crear)(['condicion' => CondicionVenta::ControlEspecial]);
    app(ActivarProductoDesdeMaestro::class)->handle($local->id, '9500', $this->administrador->id);
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);
    CatalogoMaestro::query()->where('cum', '30011111-1')->update(['condicion_venta' => 'bajo_formula', 'requiere_cadena_frio' => false, 'clasificado_at' => now()]);

    expect(fn () => app(FusionarReferenciaLocal::class)->handle($local->id, $this->regente->id))->toThrow(ReferenciaLocalRechazada::class, 'no pasa a otra condición en silencio');
});

it('descartar la propuesta borra el CUM y no se vuelve a proponer', function () {
    $local = ($this->crear)();
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);

    app(DescartarFusion::class)->handle($local->id, $this->regente->id);
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);

    expect([$local->fresh()->cum_invima, $local->fresh()->fusion_propuesta_con])->toBe([null, null])
        ->and(RegistroAuditoria::query()->where('accion', 'catalogo_maestro.fusion_descartada')->count())->toBe(1);
});

it('fusionar o descartar lo decide solo el regente, y solo sobre las de su droguería', function () {
    $local = ($this->crear)();
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);

    expect(fn () => app(FusionarReferenciaLocal::class)->handle($local->id, $this->administrador->id))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DescartarFusion::class)->handle($local->id, $this->administrador->id))->toThrow(AuthorizationException::class);

    // El regente de otra droguería no alcanza la referencia de esta.
    $otra = enDrogueria(Drogueria::factory()->create());
    $regenteDeOtra = User::factory()->deDrogueria($otra)->create();
    PersonalSanitario::factory()->for($regenteDeOtra, 'usuario')->create();
    $regenteDeOtra->assignRole(RolBase::DirectorTecnico->value);
    expect(fn () => app(FusionarReferenciaLocal::class)->handle($local->id, $regenteDeOtra->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => app(DescartarFusion::class)->handle($local->id, $regenteDeOtra->id))->toThrow(ModelNotFoundException::class);
});

it('una local que el INVIMA ya trae no se activa: se fusiona primero; la pantalla de activar lo dice', function () {
    $local = ($this->crear)();
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);

    expect(fn () => app(ActivarProductoDesdeMaestro::class)->handle($local->id, '9500', $this->administrador->id))
        ->toThrow(ActivacionRechazada::class, 'tiene que fusionarla antes');

    $administrador = $this->administrador;
    $administrador->forceFill(['two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();
    Livewire::actingAs($administrador)->test(ActivarMedicamento::class)
        ->set('buscar', 'dolorfin')
        ->assertSee('Referencia local')
        ->assertSee('El INVIMA ya la trae')
        ->assertDontSeeHtml('wire:click="elegir('.$local->id.')"');
});

// --- Corregir -----------------------------------------------------------------------------

it('el regente corrige el registro, su vencimiento y el CUM; otro CUM borra la propuesta vieja', function () {
    $local = ($this->crear)();
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);
    expect($local->fresh()->fusion_propuesta_con)->not->toBeNull();

    $corregida = app(EditarReferenciaLocal::class)
        ->handle($local->id, $local->fresh()->version, 'INVIMA 2026M-0099999-R1', '2033-05-01', '30011111-07', $this->regente->id, $this->hoy);

    expect([$corregida->registro_sanitario, $corregida->vence_registro->format('Y-m-d'), $corregida->cum_invima, $corregida->fusion_propuesta_con])
        ->toBe(['INVIMA 2026M-0099999-R1', '2033-05-01', '30011111-7', null])
        ->and(RegistroAuditoria::query()->where('accion', 'catalogo_maestro.local_corregida')->sole()->antes_json['cum_invima'])->toBe('30011111-1');
});

it('corregir: vencido, otra versión, un CUM repetido o sin ser regente, se rechaza', function () {
    $local = ($this->crear)();
    CatalogoMaestro::factory()->create(['cum' => '30011111-5']);
    $editar = fn (array $cambios = []) => app(EditarReferenciaLocal::class)->handle(...array_merge([
        'localId' => $local->id, 'versionVista' => $local->fresh()->version, 'registroSanitario' => 'INVIMA 2026M-0099999',
        'venceRegistro' => '2032-01-01', 'cumInvima' => '30011111-1', 'userId' => $this->regente->id, 'hoy' => $this->hoy,
    ], $cambios));

    expect(fn () => $editar(['venceRegistro' => '2026-11-18']))->toThrow(ReferenciaLocalRechazada::class, 'ya venció')
        ->and(fn () => $editar(['versionVista' => 99]))->toThrow(ReferenciaLocalRechazada::class, 'Otra persona')
        ->and(fn () => $editar(['cumInvima' => '30011111-5']))->toThrow(ReferenciaLocalRechazada::class, 'Ya está en el maestro')
        ->and(fn () => $editar(['userId' => $this->administrador->id]))->toThrow(AuthorizationException::class);
    expect($local->fresh()->vence_registro->format('Y-m-d'))->toBe('2031-01-10');
});

it('reindexar el maestro no borra las referencias locales del buscador', function () {
    $local = ($this->crear)();
    app()->forgetInstance(DrogueriaActual::class);   // la terminal no tiene droguería

    $this->artisan('catalogo:reindexar')->assertSuccessful();

    enDrogueria($this->drogueria);
    expect(app(BuscarEnMaestro::class)->buscar('dolorfin')->pluck('id')->all())->toContain($local->id);
});

it('la propuesta de una local de otra droguería queda en la bitácora de esa droguería', function () {
    $otra = enDrogueria(Drogueria::factory()->create());
    $regenteDeOtra = User::factory()->deDrogueria($otra)->create();
    PersonalSanitario::factory()->for($regenteDeOtra, 'usuario')->create();
    $regenteDeOtra->assignRole(RolBase::DirectorTecnico->value);
    $local = ($this->crear)(quien: $regenteDeOtra);

    enDrogueria($this->drogueria);
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);

    expect(CatalogoMaestro::withoutGlobalScope('visibles')->find($local->id)->fusion_propuesta_con)->not->toBeNull()
        ->and(RegistroAuditoria::withoutGlobalScopes()->where('accion', 'catalogo_maestro.fusion_propuesta')->sole()->drogueria_id)->toBe($otra->id);
});

// --- Las pantallas ---------------------------------------------------------------------

it('desde la pantalla: el regente la crea y vuelve a la lista con el aviso', function () {
    Livewire::actingAs($this->regente)->test(PantallaCrear::class)
        ->set([
            'nombreComercial' => 'DOLORFIN 500 MG', 'principioActivo' => 'ACETAMINOFEN', 'concentracion' => '500 mg',
            'formaFarmaceutica' => 'TABLETA', 'viaAdministracion' => 'ORAL', 'presentacionComercial' => 'CAJA X 30 TABLETAS',
            'titular' => 'LABORATORIO NUEVO S.A.S', 'registroSanitario' => 'INVIMA 2026M-0099999', 'venceRegistro' => '2031-01-10',
            'cumInvima' => '30011111-1', 'condicion' => 'venta_libre', 'cadenaFrio' => 'no',
        ])
        ->call('crear')
        ->assertHasNoErrors()
        ->assertRedirect(route('panel.maestro.locales'));

    expect(CatalogoMaestro::query()->where('origen', 'local')->sole()->nombre_comercial)->toBe('DOLORFIN 500 MG');
});

it('desde la pantalla: cada error va a su campo, y sin decidir cómo se vende no se crea', function () {
    Livewire::actingAs($this->regente)->test(PantallaCrear::class)
        ->call('crear')
        ->assertHasErrors(['condicion', 'cadenaFrio'])
        ->set(['condicion' => 'venta_libre', 'cadenaFrio' => 'no', 'nombreComercial' => 'DOLORFIN', 'principioActivo' => 'ACETAMINOFEN',
            'concentracion' => '500 mg', 'formaFarmaceutica' => 'TABLETA', 'viaAdministracion' => 'ORAL', 'presentacionComercial' => 'CAJA',
            'titular' => 'LABORATORIO', 'registroSanitario' => 'INVIMA 2026M-0099999', 'venceRegistro' => '2026-01-01'])
        ->call('crear')
        ->assertHasErrors(['venceRegistro']);

    expect(CatalogoMaestro::query()->where('origen', 'local')->count())->toBe(0);
});

it('desde la pantalla: la lista muestra la propuesta y el regente la fusiona; el inicio lo avisa', function () {
    $local = ($this->crear)();
    ($this->crear)(['registroSanitario' => 'INVIMA 2026M-0099997', 'cumInvima' => null, 'nombreComercial' => 'OTRA LOCAL']);   // sin propuesta: no cuenta
    ($this->importar)([1 => 'ACETAMINOFEN 500 MG NUEVO']);

    Livewire::actingAs($this->regente)->test(AlertaAvisosInvima::class)
        ->assertSee('El INVIMA ya trae una de sus referencias locales');

    Livewire::actingAs($this->regente)->test(PantallaLocales::class)
        ->assertSee('El INVIMA ya trae el CUM 30011111-1')
        ->call('fusionar', $local->id)
        ->assertHasNoErrors()
        ->assertSee('Fusionada con «');

    expect($local->fresh()->fusionada_con)->not->toBeNull();
});

it('el administrador no entra a las referencias locales', function () {
    Livewire::actingAs($this->administrador)->test(PantallaLocales::class)->assertForbidden();
    Livewire::actingAs($this->administrador)->test(PantallaCrear::class)->assertForbidden();
});
