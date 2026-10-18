<?php

use App\Modules\Identidad\Contracts\ConsultaPersonalSanitario;
use App\Modules\Identidad\Contracts\RegistroSanitario;
use App\Modules\Identidad\Models\PersonalSanitario;
use App\Modules\Identidad\Models\User;
use Carbon\CarbonImmutable;

/*
 * El contrato con el que Formulas verificará R09 sin importar los modelos de
 * Identidad. Se usa siempre por la interfaz, resuelta desde el contenedor.
 */

beforeEach(fn () => enDrogueria());

function consultarRegistroVigente(int $userId, string $fecha): ?RegistroSanitario
{
    return app(ConsultaPersonalSanitario::class)->registroVigente($userId, new DateTimeImmutable($fecha));
}

it('devuelve el registro vigente en la fecha consultada, con fechas de PHP y no de Carbon', function () {
    $registro = PersonalSanitario::factory()->vigenteHasta('2026-12-31')->create([
        'numero_registro' => 'RF-001234',
        'entidad_expide' => 'Secretaría de Salud del Caquetá',
    ]);

    $vigente = consultarRegistroVigente($registro->user_id, '2026-12-31');

    expect($vigente)->toEqual(new RegistroSanitario(
        userId: $registro->user_id,
        numeroRegistro: 'RF-001234',
        entidadExpide: 'Secretaría de Salud del Caquetá',
        vigenciaHasta: new DateTimeImmutable('2026-12-31'),
    ))->and($vigente->vigenciaHasta::class)->toBe(DateTimeImmutable::class);
});

it('la fecha la pone quien pregunta, no el reloj', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-18 10:00'));
    $registro = PersonalSanitario::factory()->vigenteHasta('2026-12-31')->create();
    $yaVencido = PersonalSanitario::factory()->vigenteHasta('2026-10-01')->create();

    expect(consultarRegistroVigente($registro->user_id, '2026-12-31'))->not->toBeNull()
        ->and(consultarRegistroVigente($registro->user_id, '2027-01-01'))->toBeNull()
        ->and(consultarRegistroVigente($yaVencido->user_id, '2026-09-30'))->not->toBeNull();
});

it('no devuelve nada sin registro, con el registro vencido en esa fecha o desactivado', function () {
    $sinRegistro = User::factory()->create();
    $vencido = PersonalSanitario::factory()->vigenteHasta('2026-10-17')->create();
    $desactivado = PersonalSanitario::factory()->vigenteHasta('2027-12-31')->inactivo()->create();

    expect(consultarRegistroVigente($sinRegistro->id, '2026-10-18'))->toBeNull()
        ->and(consultarRegistroVigente($vencido->user_id, '2026-10-18'))->toBeNull()
        ->and(consultarRegistroVigente($desactivado->user_id, '2026-10-18'))->toBeNull();
});

it('con varios registros vigentes devuelve el que vence más tarde', function () {
    $regente = User::factory()->create();
    PersonalSanitario::factory()->for($regente, 'usuario')->vigenteHasta('2027-06-30')->create(['numero_registro' => 'RF-ANTERIOR']);
    PersonalSanitario::factory()->for($regente, 'usuario')->vigenteHasta('2028-06-30')->create(['numero_registro' => 'RF-RENOVADO']);

    expect(consultarRegistroVigente($regente->id, '2026-10-18')?->numeroRegistro)->toBe('RF-RENOVADO');
});
