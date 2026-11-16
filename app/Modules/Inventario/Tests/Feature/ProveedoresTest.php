<?php

use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\AutorizarProveedor;
use App\Modules\Inventario\Actions\GuardarProveedor;
use App\Modules\Inventario\Actions\RevocarAutorizacionProveedor;
use App\Modules\Inventario\Data\DatosProveedor;
use App\Modules\Inventario\Enums\EstadoAutorizacion;
use App\Modules\Inventario\Exceptions\ProveedorRechazado;
use App\Modules\Inventario\Livewire\FichaProveedor;
use App\Modules\Inventario\Livewire\ListaProveedores;
use App\Modules\Inventario\Models\Proveedor;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * Proveedores y su autorización (HU-04.3a).
 */

function conDosPasos(User $usuario): User
{
    $usuario->forceFill([
        'two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt('[]'),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $usuario;
}

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->administrador = conDosPasos(User::factory()->deDrogueria($this->drogueria)->create());
    $this->administrador->assignRole(RolBase::Administrador->value);

    $this->regente = conDosPasos(User::factory()->deDrogueria($this->drogueria)->create());
    $this->registro = PersonalSanitario::factory()->for($this->regente, 'usuario')->create();
    $this->regente->assignRole(RolBase::DirectorTecnico->value);

    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create();
    $this->vendedor->assignRole(RolBase::Vendedor->value);

    $this->hoy = new DateTimeImmutable('2026-11-16');

    $this->guardar = fn (array $cambios = [], ?int $proveedorId = null, ?int $version = null, ?int $userId = null) => app(GuardarProveedor::class)->handle(
        new DatosProveedor(...[
            'nombre' => 'Distribuidora Caquetá', 'nit' => '890.903.938-8', 'contacto' => 'Marta Gómez', 'telefono' => '313 452 6797',
            'email' => 'Ventas@Distribuidora.co', 'formatoLista' => 'excel', 'diasEntrega' => '3', 'activo' => true, ...$cambios,
        ]),
        $userId ?? $this->administrador->id,
        $proveedorId,
        $version,
    );

    $this->autorizar = fn (Proveedor $proveedor, string $soporte = 'Concepto sanitario favorable, acta 123 de 2026', ?string $vence = null, ?int $userId = null) => app(AutorizarProveedor::class)->handle(
        $proveedor->id, $proveedor->fresh()->version, $soporte, $vence, $userId ?? $this->regente->id, $this->hoy,
    );
});

// --- Crear y editar --------------------------------------------------------

it('el administrador crea el proveedor con el NIT limpio, y la bitácora no guarda los datos de la persona de contacto', function () {
    $proveedor = ($this->guardar)();

    expect($proveedor->nit)->toBe('890903938-8')
        ->and($proveedor->email)->toBe('ventas@distribuidora.co')
        ->and($proveedor->dias_entrega)->toBe(3)
        ->and($proveedor->version)->toBe(0)
        ->and($proveedor->autorizado_at)->toBeNull()
        ->and(RegistroAuditoria::query()->where('accion', 'proveedor.creado')->sole()->despues_json)->toEqual([
            'nombre' => 'Distribuidora Caquetá', 'nit' => '890903938-8', 'formato_lista' => 'excel', 'dias_entrega' => 3, 'activo' => true,
        ]);
});

it('no repite el NIT en la droguería, aunque se escriba distinto; en otra droguería sí puede estar', function () {
    ($this->guardar)();

    expect(fn () => ($this->guardar)(['nombre' => 'Otro', 'nit' => '890903938 - 8']))->toThrow(ProveedorRechazado::class, 'Ya hay un proveedor con ese NIT')
        ->and(fn () => ($this->guardar)(['nombre' => 'Otro', 'nit' => '0890903938-8']))->toThrow(ProveedorRechazado::class, 'Ya hay un proveedor con ese NIT');

    $otra = Drogueria::factory()->create();
    enDrogueria($otra);
    $otroAdministrador = User::factory()->deDrogueria($otra)->create();
    $otroAdministrador->assignRole(RolBase::Administrador->value);
    expect(($this->guardar)(userId: $otroAdministrador->id)->nit)->toBe('890903938-8');
});

it('rechaza datos que no sirven, cada uno en su campo', function (array $cambios, string $campo) {
    try {
        ($this->guardar)($cambios);
        $this->fail('Debió rechazarse.');
    } catch (ProveedorRechazado $rechazo) {
        expect($rechazo->campo)->toBe($campo);
    }

    expect(Proveedor::count())->toBe(0);
})->with([
    'nombre vacío' => [['nombre' => ' '], 'nombre'],
    'nombre largo' => [['nombre' => str_repeat('a', 151)], 'nombre'],
    'NIT sin dígito' => [['nit' => '890903938'], 'nit'],
    'NIT con el dígito equivocado' => [['nit' => '890903938-7'], 'nit'],
    'teléfono con letras' => [['telefono' => 'llamar a Marta'], 'telefono'],
    'correo inválido' => [['email' => 'ventas@'], 'email'],
    'formato inexistente' => [['formatoLista' => 'word'], 'formatoLista'],
    'días de más' => [['diasEntrega' => '400'], 'diasEntrega'],
    'días con letras' => [['diasEntrega' => 'tres'], 'diasEntrega'],
]);

it('los datos de contacto son opcionales y se pueden borrar', function () {
    $proveedor = ($this->guardar)();

    $editado = ($this->guardar)(['contacto' => '', 'telefono' => '  ', 'email' => ''], $proveedor->id, $proveedor->version);

    expect($editado->only(['contacto', 'telefono', 'email']))->toBe(['contacto' => null, 'telefono' => null, 'email' => null]);
});

it('al editar, la bitácora dice que el contacto cambió pero no a qué', function () {
    $proveedor = ($this->guardar)();

    ($this->guardar)(['telefono' => '320 000 0000'], $proveedor->id, $proveedor->version);

    $registro = RegistroAuditoria::query()->where('accion', 'proveedor.editado')->sole();
    expect($registro->despues_json['contacto_cambio'])->toBeTrue()
        ->and(json_encode($registro->antes_json).json_encode($registro->despues_json))->not->toContain('313')->not->toContain('320')->not->toContain('Marta')->not->toContain('ventas@');
});

it('si otro guardó antes, la segunda edición no pisa: avisa el conflicto', function () {
    $proveedor = ($this->guardar)();
    ($this->guardar)(['diasEntrega' => '5'], $proveedor->id, 0);

    expect(fn () => ($this->guardar)(['nombre' => 'Pisado'], $proveedor->id, 0))->toThrow(ProveedorRechazado::class, 'Alguien más cambió');
    expect($proveedor->fresh()->nombre)->toBe('Distribuidora Caquetá')->and($proveedor->fresh()->version)->toBe(1);
});

it('cambiarle el nombre o el NIT a un proveedor autorizado le quita la autorización', function (array $cambios) {
    $proveedor = ($this->guardar)();
    ($this->autorizar)($proveedor);

    $editado = ($this->guardar)($cambios, $proveedor->id, $proveedor->fresh()->version);

    expect($editado->autorizado_at)->toBeNull()
        ->and($editado->autorizacion_soporte)->toBeNull()
        ->and(RegistroAuditoria::query()->where('accion', 'proveedor.editado')->sole()->despues_json['autorizacion'])->toContain('se cayó');
})->with([
    'nombre' => [['nombre' => 'Distribuidora Caquetá SAS']],
    'NIT' => [['nit' => '800197268-4']],
]);

it('cambiar otros datos de un proveedor autorizado no le quita la autorización', function () {
    $proveedor = ($this->guardar)();
    ($this->autorizar)($proveedor);

    $editado = ($this->guardar)(['telefono' => '320 000 0000', 'diasEntrega' => '8', 'nit' => '890903938-8'], $proveedor->id, $proveedor->fresh()->version);

    expect($editado->autorizado_at)->not->toBeNull();
});

// --- Autorizar y revocar -----------------------------------------------------

it('el regente autoriza con el soporte y la fecha, y queda firmado por él', function () {
    $proveedor = ($this->guardar)();

    $autorizado = ($this->autorizar)($proveedor, vence: '2027-06-30');

    expect($autorizado->autorizado_por)->toBe($this->regente->id)
        ->and($autorizado->autorizacion_soporte)->toBe('Concepto sanitario favorable, acta 123 de 2026')
        ->and($autorizado->autorizacion_vence->format('Y-m-d'))->toBe('2027-06-30')
        ->and($autorizado->autorizado_at->format('Y-m-d'))->toBe('2026-11-16')
        ->and(RegistroAuditoria::query()->where('accion', 'proveedor.autorizado')->sole()->user_id)->toBe($this->regente->id);
});

it('ni el administrador, ni el vendedor, ni un regente con el registro vencido autorizan', function () {
    $proveedor = ($this->guardar)();

    expect(fn () => ($this->autorizar)($proveedor, userId: $this->administrador->id))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->autorizar)($proveedor, userId: $this->vendedor->id))->toThrow(AuthorizationException::class);

    $this->registro->update(['vigencia_hasta' => now()->subDay()->toDateString()]);
    expect(fn () => ($this->autorizar)($proveedor))->toThrow(AuthorizationException::class);

    expect($proveedor->fresh()->autorizado_at)->toBeNull();
});

it('ni el regente ni el vendedor crean o editan proveedores', function () {
    expect(fn () => ($this->guardar)(userId: $this->regente->id))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->guardar)(userId: $this->vendedor->id))->toThrow(AuthorizationException::class);
});

it('no autoriza sin soporte, con el soporte vencido, a un inactivo ni sobre una versión vieja', function () {
    $proveedor = ($this->guardar)();

    expect(fn () => ($this->autorizar)($proveedor, 'visto'))->toThrow(ProveedorRechazado::class, 'qué documento verificaste')
        ->and(fn () => ($this->autorizar)($proveedor, vence: '2026-11-15'))->toThrow(ProveedorRechazado::class, 'ya pasó');

    $inactivo = ($this->guardar)(['activo' => false], $proveedor->id, 0);
    expect(fn () => ($this->autorizar)($inactivo))->toThrow(ProveedorRechazado::class, 'inactivo');

    expect(fn () => app(AutorizarProveedor::class)->handle($proveedor->id, 0, 'Concepto sanitario favorable', null, $this->regente->id, $this->hoy))
        ->toThrow(ProveedorRechazado::class, 'Alguien más cambió');
});

it('un soporte que vence hoy todavía autoriza', function () {
    expect(($this->autorizar)(($this->guardar)(), vence: '2026-11-16')->autorizadoEn($this->hoy))->toBeTrue();
});

it('el regente revoca con motivo: la autorización se borra y el motivo queda en la bitácora', function () {
    $proveedor = ($this->autorizar)(($this->guardar)(), vence: '2027-06-30');

    expect(fn () => app(RevocarAutorizacionProveedor::class)->handle($proveedor->id, $proveedor->version, 'no', $this->regente->id))
        ->toThrow(ProveedorRechazado::class, 'por qué se revoca');

    $revocado = app(RevocarAutorizacionProveedor::class)->handle($proveedor->id, $proveedor->version, 'Le cancelaron el concepto sanitario', $this->regente->id);

    $registro = RegistroAuditoria::query()->where('accion', 'proveedor.autorizacion_revocada')->sole();
    expect($revocado->autorizado_at)->toBeNull()
        ->and($revocado->autorizacion_vence)->toBeNull()
        ->and($registro->antes_json)->toEqual(['soporte' => 'Concepto sanitario favorable, acta 123 de 2026', 'vence' => '2027-06-30'])
        ->and($registro->despues_json)->toEqual(['motivo' => 'Le cancelaron el concepto sanitario']);

    expect(fn () => app(RevocarAutorizacionProveedor::class)->handle($proveedor->id, $revocado->version, 'otra vez', $this->regente->id))
        ->toThrow(ProveedorRechazado::class, 'no está autorizado');
});

it('solo el regente revoca: ni el administrador ni el vendedor', function () {
    $proveedor = ($this->autorizar)(($this->guardar)());

    foreach ([$this->administrador, $this->vendedor] as $usuario) {
        expect(fn () => app(RevocarAutorizacionProveedor::class)->handle($proveedor->id, $proveedor->version, 'No me gusta este proveedor', $usuario->id))
            ->toThrow(AuthorizationException::class);
    }

    expect($proveedor->fresh()->autorizado_at)->not->toBeNull();
});

// --- «Autorizado», en sus dos formas ------------------------------------------

it('«autorizado en un día» dice lo mismo en PHP y en la base: activo, autorizado y vigente ese día', function () {
    $casos = [
        'sin autorizar' => [Proveedor::factory()->create(), false],
        'sin fecha' => [Proveedor::factory()->autorizado()->create(), true],
        'vence hoy' => [Proveedor::factory()->autorizado('2026-11-16')->create(), true],
        'venció ayer' => [Proveedor::factory()->autorizado('2026-11-15')->create(), false],
        'inactivo' => [Proveedor::factory()->autorizado()->inactivo()->create(), false],
    ];
    $enLaBase = Proveedor::query()->autorizadosEn($this->hoy)->pluck('id')->all();

    foreach ($casos as $nombre => [$proveedor, $esperado]) {
        expect($proveedor->fresh()->autorizadoEn($this->hoy))->toBe($esperado, "PHP: {$nombre}")
            ->and(in_array($proveedor->id, $enLaBase, true))->toBe($esperado, "base: {$nombre}");
    }
});

it('la base no admite una autorización a medias, ni escribiendo a mano', function () {
    $proveedor = Proveedor::factory()->create();

    expect(fn () => DB::table('proveedores')->where('id', $proveedor->id)->update(['autorizado_at' => now()]))
        ->toThrow(QueryException::class, 'proveedores_autorizacion_completa')
        ->and(fn () => DB::table('proveedores')->where('id', $proveedor->id)->update(['autorizacion_vence' => '2027-01-01']))
        ->toThrow(QueryException::class, 'proveedores_autorizacion_completa');
});

// --- Las pantallas -------------------------------------------------------------

it('la lista la ven el administrador y el regente; el vendedor recibe 403 y queda en la bitácora', function () {
    Proveedor::factory()->autorizado('2026-12-31')->create(['nombre' => 'Copidrogas Florencia']);

    $this->actingAs($this->administrador)->get('/panel/proveedores')->assertOk()->assertSee('Copidrogas Florencia')->assertSee('Nuevo proveedor');
    $this->actingAs($this->regente)->get('/panel/proveedores')->assertOk()->assertSee('Autorizado hasta el 31/12/2026')->assertDontSee('Nuevo proveedor');

    $this->actingAs($this->vendedor)->get('/panel/proveedores')->assertForbidden();
    expect(RegistroAuditoria::query()->where('accion', 'usuario.acceso_denegado')->sole()->despues_json['permiso'])
        ->toBe('proveedores.gestionar|proveedores.autorizar');
});

it('el regente no entra a crear proveedores, y nadie ve la ficha de un proveedor de otra droguería', function () {
    $this->actingAs($this->regente)->get('/panel/proveedores/nuevo')->assertForbidden();
    // La pantalla también lo niega, no solo la ruta.
    Livewire::actingAs($this->regente)->test(FichaProveedor::class)->assertForbidden();

    // Inactiva: con dos activas, el sitio no sabría cuál es la suya y fallaría cerrado.
    $ajeno = Proveedor::factory()->deDrogueria(Drogueria::factory()->create(['activa' => false]))->create();
    $this->actingAs($this->administrador)->get("/panel/proveedores/{$ajeno->id}")->assertNotFound();
});

it('desde la pantalla: el administrador crea, y el regente autoriza', function () {
    Livewire::actingAs($this->administrador)->test(FichaProveedor::class)
        ->set(['nombre' => 'Drogueros del Sur', 'nit' => '800197268-4', 'formatoLista' => 'pdf'])
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertRedirect(route('panel.proveedores.ficha', Proveedor::sole()->id));

    $proveedor = Proveedor::sole();
    $this->actingAs($this->administrador)->get(route('panel.proveedores.ficha', $proveedor->id))->assertSee('El regente tiene que autorizarlo');

    Livewire::actingAs($this->regente)->test(FichaProveedor::class, ['proveedor' => $proveedor->id])
        ->assertSee('Sin autorizar')
        ->set(['soporte' => 'Concepto sanitario favorable, acta 77 de 2026', 'vence' => '2099-01-31'])
        ->call('autorizar')
        ->assertHasNoErrors()
        ->assertSee('Autorizado hasta el 31/01/2099');

    expect($proveedor->fresh()->autorizado_por)->toBe($this->regente->id);
});

it('desde la pantalla: el regente no puede guardar los datos, aunque llame la acción', function () {
    $proveedor = ($this->guardar)();

    // La acción lo niega a quien firma; Livewire lo responde como 403.
    Livewire::actingAs($this->regente)->test(FichaProveedor::class, ['proveedor' => $proveedor->id])
        ->set('nombre', 'Cambiado por el regente')->call('guardar')
        ->assertForbidden();

    expect($proveedor->fresh()->nombre)->toBe('Distribuidora Caquetá');
});

it('desde la pantalla: dos administradores a la vez; el segundo ve el aviso y los datos actuales', function () {
    $proveedor = ($this->guardar)();
    $primero = Livewire::actingAs($this->administrador)->test(FichaProveedor::class, ['proveedor' => $proveedor->id]);
    $segundo = Livewire::actingAs($this->administrador)->test(FichaProveedor::class, ['proveedor' => $proveedor->id]);

    $primero->set('diasEntrega', '9')->call('guardar')->assertHasNoErrors();
    $segundo->set('nombre', 'Pisado')->call('guardar')
        ->assertHasErrors(['version'])
        ->assertSet('nombre', 'Distribuidora Caquetá')
        ->assertSet('diasEntrega', '9');

    expect($proveedor->fresh()->nombre)->toBe('Distribuidora Caquetá');
});

it('desde la pantalla: la versión y el proveedor no se cambian desde el navegador', function () {
    $proveedor = ($this->guardar)();
    $pantalla = Livewire::actingAs($this->administrador)->test(FichaProveedor::class, ['proveedor' => $proveedor->id]);

    foreach (['version', 'proveedorId'] as $propiedad) {
        expect(fn () => $pantalla->set($propiedad, 99))->toThrow(CannotUpdateLockedPropertyException::class);
    }
});

it('desde la pantalla: la lista busca por nombre o por NIT', function () {
    Proveedor::factory()->create(['nombre' => 'Copidrogas', 'nit' => '890903938-8']);
    Proveedor::factory()->create(['nombre' => 'Drogueros del Sur', 'nit' => '800197268-4']);

    Livewire::actingAs($this->administrador)->test(ListaProveedores::class)
        ->set('buscar', 'copi')->assertSee('Copidrogas')->assertDontSee('Drogueros del Sur')
        ->set('buscar', '800.197')->assertSee('Drogueros del Sur')->assertDontSee('Copidrogas')
        // Copiado completo de la factura, con el dígito de verificación.
        ->set('buscar', '890.903.938-8')->assertSee('Copidrogas')->assertDontSee('Drogueros del Sur');
});

it('reactivar un proveedor autorizado le quita la autorización: el regente lo verifica otra vez', function () {
    $proveedor = ($this->autorizar)(($this->guardar)());
    $inactivo = ($this->guardar)(['activo' => false], $proveedor->id, $proveedor->version);
    expect($inactivo->autorizado_at)->not->toBeNull();

    $reactivado = ($this->guardar)(['activo' => true], $inactivo->id, $inactivo->version);

    expect($reactivado->autorizado_at)->toBeNull()
        ->and(RegistroAuditoria::query()->where('accion', 'proveedor.editado')->latest('id')->first()->despues_json['autorizacion'])->toBe('se cayó: se reactivó');
});

it('una fecha que no existe no se convierte en otra: se rechaza', function (string $vence) {
    $proveedor = ($this->guardar)();

    expect(fn () => ($this->autorizar)($proveedor, vence: $vence))->toThrow(ProveedorRechazado::class, 'una fecha que exista');
    expect($proveedor->fresh()->autorizado_at)->toBeNull();
})->with(['2027-02-31', '2026-13-45', '30/06/2027', 'mañana']);

it('guardar sin cambios no sube la versión ni escribe en la bitácora', function () {
    $proveedor = ($this->guardar)();

    $igual = ($this->guardar)([], $proveedor->id, $proveedor->version);

    expect($igual->version)->toBe(0)
        ->and(RegistroAuditoria::query()->where('accion', 'proveedor.editado')->count())->toBe(0);
});

it('un nombre guardado con espacios de más no cuenta como cambio de nombre', function () {
    $proveedor = Proveedor::factory()->autorizado()->create(['nombre' => 'Distribuidora  Caquetá ', 'nit' => '890903938-8']);

    $editado = ($this->guardar)(['telefono' => '320 000 0000'], $proveedor->id, $proveedor->version);

    expect($editado->autorizado_at)->not->toBeNull();
});

it('si la base falla al guardar, el error no lleva los datos de contacto', function () {
    DB::beforeExecuting(function (string $sql) {
        if (str_starts_with($sql, 'insert into `proveedores`')) {
            // Un error de base cualquiera, que no es de unicidad (un deadlock, un corte).
            DB::statement('select * from tabla_que_no_existe');
        }
    });

    try {
        ($this->guardar)();
        $this->fail('Debió fallar.');
    } catch (RuntimeException $error) {
        expect($error->getMessage())->not->toContain('313')->not->toContain('Marta')->not->toContain('insert')
            ->and($error->getPrevious())->toBeNull();
    }
});

it('la etiqueta dice el motivo: inactivo aunque también esté vencido, vencido, sin autorizar', function () {
    $hoy = $this->hoy;
    expect(Proveedor::factory()->autorizado('2026-11-01')->inactivo()->create()->fresh()->estadoAutorizacionEn($hoy))->toBe(EstadoAutorizacion::Inactivo)
        ->and(Proveedor::factory()->autorizado('2026-11-01')->create()->fresh()->estadoAutorizacionEn($hoy))->toBe(EstadoAutorizacion::Vencida)
        ->and(Proveedor::factory()->create()->fresh()->estadoAutorizacionEn($hoy))->toBe(EstadoAutorizacion::SinAutorizar);
});
