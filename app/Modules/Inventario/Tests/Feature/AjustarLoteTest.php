<?php

use App\Modules\Catalogo\Models\CatalogoMaestro;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Identidad\Database\Seeders\RolesYPermisosSeeder;
use App\Modules\Identidad\Enums\RolBase;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use App\Modules\Inventario\Actions\AjustarLote;
use App\Modules\Inventario\Actions\DescontarPorFefo;
use App\Modules\Inventario\Enums\EstadoLote;
use App\Modules\Inventario\Exceptions\AjusteRechazado;
use App\Modules\Inventario\Livewire\LotesDelProducto;
use App\Modules\Inventario\Models\Lote;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Shared\Enums\CondicionVenta;
use App\Modules\Shared\Enums\TipoMovimiento;
use App\Support\Auditoria\RegistroAuditoria;
use App\Support\Tenancy\Drogueria;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
 * Ajustar el inventario por conteo físico (HU-04.6, RF04-06).
 */

beforeEach(function () {
    $this->drogueria = Drogueria::factory()->create(['activa' => true]);
    enDrogueria($this->drogueria);
    (new RolesYPermisosSeeder)->run();

    $this->administrador = User::factory()->deDrogueria($this->drogueria)->create();
    $this->administrador->assignRole(RolBase::Administrador->value);
    $this->administrador->forceFill(['two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();

    $this->regente = User::factory()->deDrogueria($this->drogueria)->create();
    $this->registro = PersonalSanitario::factory()->for($this->regente, 'usuario')->create();
    $this->regente->assignRole(RolBase::DirectorTecnico->value);

    $this->vendedor = User::factory()->deDrogueria($this->drogueria)->create();
    $this->vendedor->assignRole(RolBase::Vendedor->value);

    $this->producto = Producto::factory()->create(['nombre' => 'Pañales etapa 3']);
    $this->lote = Lote::factory()->deProducto($this->producto->id, $this->drogueria->id)->conUnidades(10)->venceEl('2027-06-30')->create(['numero_lote' => 'P-77']);

    $this->claves = 0;
    $this->ajustar = fn (int $diferencia, ?Lote $lote = null, ?User $quien = null, string $motivo = 'Conteo físico del sábado', ?string $clave = null, ?int $visto = null) => app(AjustarLote::class)
        ->handle(($lote ?? $this->lote)->id, $diferencia, $motivo, $clave ?? 'AJ-'.(++$this->claves), ($quien ?? $this->administrador)->id, $visto);
});

it('un ajuste positivo y uno negativo dejan su movimiento con el motivo, quién, y los saldos', function () {
    $mas = ($this->ajustar)(3);
    $menos = ($this->ajustar)(-5);

    expect([$mas->tipo, $mas->cantidad, $mas->saldo_anterior, $mas->saldo_nuevo])->toBe([TipoMovimiento::AjustePositivo, 3, 10, 13])
        ->and([$menos->tipo, $menos->cantidad, $menos->saldo_anterior, $menos->saldo_nuevo])->toBe([TipoMovimiento::AjusteNegativo, 5, 13, 8])
        ->and($menos->motivo)->toBe('Conteo físico del sábado')
        ->and($menos->user_id)->toBe($this->administrador->id)
        ->and($menos->documento_tipo)->toBe(AjustarLote::DOCUMENTO)
        ->and($this->lote->fresh()->cantidad_actual)->toBe(8);
});

it('nunca deja el lote en negativo: quitar más de lo que hay se rechaza', function () {
    expect(fn () => ($this->ajustar)(-11))->toThrow(AjusteRechazado::class, 'tiene 10 unidades');
    expect($this->lote->fresh()->cantidad_actual)->toBe(10)->and(MovimientoInventario::count())->toBe(0);
});

it('en cero queda agotado; si vuelve a tener unidades, disponible; un lote bloqueado conserva su estado', function () {
    ($this->ajustar)(-10);
    expect($this->lote->fresh()->estado)->toBe(EstadoLote::Agotado);

    ($this->ajustar)(2);
    expect($this->lote->fresh()->estado)->toBe(EstadoLote::Disponible);

    $bloqueado = Lote::factory()->deProducto($this->producto->id, $this->drogueria->id)->conUnidades(4)->bloqueado()->create();
    ($this->ajustar)(-4, $bloqueado);
    ($this->ajustar)(1, $bloqueado);
    expect($bloqueado->fresh()->estado)->toBe(EstadoLote::Bloqueado);
});

it('exige motivo y una diferencia: sin cambios no hay ajuste', function () {
    expect(fn () => ($this->ajustar)(2, motivo: '  '))->toThrow(AjusteRechazado::class, 'por qué se ajusta')
        ->and(fn () => ($this->ajustar)(0))->toThrow(AjusteRechazado::class, 'nada que ajustar');
    expect(MovimientoInventario::count())->toBe(0);
});

it('el mismo ajuste enviado dos veces se aplica una', function () {
    ($this->ajustar)(-2, clave: 'AJ-REPETIDO');
    $otra = ($this->ajustar)(-2, clave: 'AJ-REPETIDO');

    expect($this->lote->fresh()->cantidad_actual)->toBe(8)->and(MovimientoInventario::count())->toBe(1)->and($otra->saldo_nuevo)->toBe(8);
});

it('ajustan el regente y el administrador; el vendedor no', function () {
    expect(($this->ajustar)(1, quien: $this->regente)->user_id)->toBe($this->regente->id)
        ->and(fn () => ($this->ajustar)(1, quien: $this->vendedor))->toThrow(AuthorizationException::class);
});

it('un medicamento de control especial solo lo ajusta el regente, y con el registro vigente', function () {
    $controlado = Producto::factory()->medicamento(CondicionVenta::ControlEspecial)->create();
    $lote = Lote::factory()->deProducto($controlado->id, $this->drogueria->id)->conUnidades(5)->create();

    expect(fn () => ($this->ajustar)(-1, $lote, $this->administrador))->toThrow(AuthorizationException::class, 'control especial');
    expect(($this->ajustar)(-1, $lote, $this->regente)->saldo_nuevo)->toBe(4);

    $this->registro->update(['vigencia_hasta' => now()->subDay()->toDateString()]);
    expect(fn () => ($this->ajustar)(-1, $lote, $this->regente))->toThrow(AuthorizationException::class);
    expect($lote->fresh()->cantidad_actual)->toBe(4);
});

it('un reenvío que ya no cabría en el saldo devuelve lo hecho, sin un error falso de negativo', function () {
    ($this->ajustar)(-10, clave: 'AJ-TODO');
    $otra = ($this->ajustar)(-10, clave: 'AJ-TODO');

    expect($otra->saldo_nuevo)->toBe(0)->and(MovimientoInventario::count())->toBe(1);
});

it('la misma clave con otra diferencia u otro lote se rechaza: no devuelve un ajuste que no es el pedido', function () {
    $otroLote = Lote::factory()->deProducto($this->producto->id, $this->drogueria->id)->conUnidades(5)->create();
    ($this->ajustar)(-2, clave: 'AJ-UNO');

    expect(fn () => ($this->ajustar)(-3, clave: 'AJ-UNO'))->toThrow(AjusteRechazado::class, 'ya guardó un ajuste distinto')
        ->and(fn () => ($this->ajustar)(2, clave: 'AJ-UNO'))->toThrow(AjusteRechazado::class, 'ya guardó un ajuste distinto')
        ->and(fn () => ($this->ajustar)(-2, $otroLote, clave: 'AJ-UNO'))->toThrow(AjusteRechazado::class, 'ya guardó un ajuste distinto');
    expect($otroLote->fresh()->cantidad_actual)->toBe(5)->and($this->lote->fresh()->cantidad_actual)->toBe(8);
});

it('si otra persona ajustó el lote después de que se abrió el ajuste, se rechaza; las ventas no lo rechazan', function () {
    $primero = ($this->ajustar)(-2, visto: 0);

    // Quien abrió antes del primer ajuste (visto 0) cuenta otra vez.
    expect(fn () => ($this->ajustar)(-2, visto: 0))->toThrow(AjusteRechazado::class, 'Otra persona ajustó este lote mientras usted contaba (de 10 a 8)');
    expect($this->lote->fresh()->cantidad_actual)->toBe(8);

    // Quien abrió después del primero, aunque luego se venda, ajusta.
    app(DescontarPorFefo::class)->handle([$this->producto->id => 1], new DateTimeImmutable('2026-11-18'), $this->administrador->id, 'venta_mostrador', 'V-9');
    expect(($this->ajustar)(-1, visto: $primero->id)->saldo_nuevo)->toBe(6);
});

it('deja en la bitácora la cantidad y el estado de antes y después, sin el motivo', function () {
    $movimiento = ($this->ajustar)(-10, motivo: 'Conteo del sábado, se rompió una caja');

    $registro = RegistroAuditoria::query()->where('accion', 'lote.ajustado')->sole();
    expect([$registro->modelo, (int) $registro->modelo_id, $registro->user_id])->toBe(['lote', $this->lote->id, $this->administrador->id])
        ->and($registro->antes_json)->toEqual(['cantidad_actual' => 10, 'estado' => 'disponible'])
        ->and($registro->despues_json)->toEqual(['cantidad_actual' => 0, 'estado' => 'agotado', 'movimiento_id' => $movimiento->id])
        ->and(json_encode([$registro->antes_json, $registro->despues_json]))->not->toContain('caja');
});

it('un medicamento por clasificar (puede ser de control especial) solo lo ajusta el regente', function () {
    $porClasificar = Producto::factory()->deMaestro(CatalogoMaestro::factory()->porClasificar()->create())->create();
    $lote = Lote::factory()->deProducto($porClasificar->id, $this->drogueria->id)->conUnidades(5)->create();

    expect(fn () => ($this->ajustar)(-1, $lote, $this->administrador))->toThrow(AuthorizationException::class, 'por clasificar');
    expect(($this->ajustar)(-1, $lote, $this->regente)->saldo_nuevo)->toBe(4);
});

it('el motivo no admite números de documento, teléfonos ni correos', function (string $motivo) {
    expect(fn () => ($this->ajustar)(-1, motivo: $motivo))->toThrow(AjusteRechazado::class, 'números de documento');
    expect(MovimientoInventario::count())->toBe(0);
})->with([
    'cédula' => 'Lo rompió el cliente 1.117.234.567',
    'celular' => 'Avisar al 313 452 6797',
    'correo' => 'Reclamo de ana@correo.com',
]);

it('un motivo con fecha y año se acepta', function () {
    expect(($this->ajustar)(-1, motivo: 'Conteo físico del 18-11-2026, caja 12')->motivo)->toBe('Conteo físico del 18-11-2026, caja 12');
});

// --- La pantalla -------------------------------------------------------------------

it('desde la pantalla: escribe lo contado y se ajusta la diferencia contra lo que mostraba', function () {
    Livewire::actingAs($this->administrador)->test(LotesDelProducto::class, ['producto' => $this->producto->id])
        ->assertSee('P-77')
        ->call('abrirAjuste', $this->lote->id)
        ->assertSee('En este momento el sistema dice')
        ->set(['contado' => '7', 'motivo' => 'Conteo físico del sábado'])
        ->call('ajustar')
        ->assertHasNoErrors()
        ->assertSee('Lote ajustado: de 10 a 7 unidades.')
        ->assertSee('Ajuste negativo');

    expect($this->lote->fresh()->cantidad_actual)->toBe(7);
});

it('desde la pantalla: si se vendió mientras contaba, la venta no se pierde', function () {
    $pantalla = Livewire::actingAs($this->administrador)->test(LotesDelProducto::class, ['producto' => $this->producto->id])
        ->call('abrirAjuste', $this->lote->id);

    // Mientras se cuenta, el mostrador vende 1.
    app(DescontarPorFefo::class)->handle([$this->producto->id => 1], new DateTimeImmutable('2026-11-18'), $this->administrador->id, 'venta_mostrador', 'V-1');

    // Contó 7 sobre los 10 que se mostraban: faltan 3, además de la venta.
    $pantalla->set(['contado' => '7', 'motivo' => 'Conteo físico'])->call('ajustar')->assertHasNoErrors()
        ->assertSee('Lote ajustado: de 9 a 6 unidades.')
        ->assertSee('de 10 a 9 unidades por ventas');

    expect($this->lote->fresh()->cantidad_actual)->toBe(6);
});

it('desde la pantalla: lo contado admite el punto de mil («1.200»)', function () {
    $grande = Lote::factory()->deProducto($this->producto->id, $this->drogueria->id)->conUnidades(1_250)->create();

    Livewire::actingAs($this->administrador)->test(LotesDelProducto::class, ['producto' => $this->producto->id])
        ->call('abrirAjuste', $grande->id)
        ->set(['contado' => '1.200', 'motivo' => 'Conteo físico'])
        ->call('ajustar')
        ->assertHasNoErrors();

    expect($grande->fresh()->cantidad_actual)->toBe(1_200);
});

it('desde la pantalla: dos personas con el ajuste abierto; la segunda que guarda tiene que volver a contar', function () {
    $primera = Livewire::actingAs($this->administrador)->test(LotesDelProducto::class, ['producto' => $this->producto->id])->call('abrirAjuste', $this->lote->id);
    $segunda = Livewire::actingAs($this->regente)->test(LotesDelProducto::class, ['producto' => $this->producto->id])->call('abrirAjuste', $this->lote->id);

    $primera->set(['contado' => '8', 'motivo' => 'Conteo físico'])->call('ajustar')->assertHasNoErrors();
    $segunda->set(['contado' => '8', 'motivo' => 'Conteo físico'])->call('ajustar')->assertHasErrors(['contado']);

    expect($this->lote->fresh()->cantidad_actual)->toBe(8);
});

it('desde la pantalla: un lote que ya tuvo ajustes antes se puede volver a ajustar', function () {
    ($this->ajustar)(-1);

    Livewire::actingAs($this->administrador)->test(LotesDelProducto::class, ['producto' => $this->producto->id])
        ->call('abrirAjuste', $this->lote->id)
        ->set(['contado' => '8', 'motivo' => 'Conteo físico'])
        ->call('ajustar')
        ->assertHasNoErrors();

    expect($this->lote->fresh()->cantidad_actual)->toBe(8);
});

it('desde la pantalla: en un medicamento de control especial el administrador no tiene el botón, y si fuerza la llamada ve el error', function () {
    $controlado = Producto::factory()->medicamento(CondicionVenta::ControlEspecial)->create();
    $lote = Lote::factory()->deProducto($controlado->id, $this->drogueria->id)->conUnidades(5)->create();

    Livewire::actingAs($this->regente)->test(LotesDelProducto::class, ['producto' => $controlado->id])
        ->assertSeeHtml('wire:click="abrirAjuste('.$lote->id.')"');
    Livewire::actingAs($this->administrador)->test(LotesDelProducto::class, ['producto' => $controlado->id])
        ->assertDontSeeHtml('wire:click="abrirAjuste')
        ->call('abrirAjuste', $lote->id)
        ->set(['contado' => '4', 'motivo' => 'Conteo físico'])
        ->call('ajustar')
        ->assertHasErrors(['contado']);

    expect($lote->fresh()->cantidad_actual)->toBe(5);
});

it('desde la pantalla: lo contado tiene que ser un número entero', function () {
    Livewire::actingAs($this->administrador)->test(LotesDelProducto::class, ['producto' => $this->producto->id])
        ->call('abrirAjuste', $this->lote->id)
        ->set(['contado' => 'siete', 'motivo' => 'Conteo físico'])
        ->call('ajustar')
        ->assertHasErrors(['contado']);
});

it('la pantalla la ve quien ve el inventario; el vendedor no tiene el botón de ajustar y el domiciliario recibe 403', function () {
    $domiciliario = User::factory()->deDrogueria($this->drogueria)->create();
    $domiciliario->assignRole(RolBase::Domiciliario->value);

    Livewire::actingAs($this->vendedor)->test(LotesDelProducto::class, ['producto' => $this->producto->id])
        ->assertSee('P-77')
        ->assertDontSeeHtml('wire:click="abrirAjuste');
    $this->actingAs($domiciliario)->get("/panel/inventario/productos/{$this->producto->id}")->assertForbidden();
});
