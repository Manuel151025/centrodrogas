<?php

use App\Modules\Identidad\Models\User;
use App\Support\Tenancy\Drogueria;
use App\Support\Tenancy\SinDrogueriaActual;

/*
 * Global scope de drogueria_id sobre users (ADR-04). El personal pertenece a
 * una droguería; los clientes, con drogueria_id nulo, a ninguna.
 */

beforeEach(function () {
    $this->norte = Drogueria::factory()->create();
    $this->sur = Drogueria::factory()->create();

    $this->vendedorNorte = User::factory()->deDrogueria($this->norte)->create();
    $this->vendedorSur = User::factory()->deDrogueria($this->sur)->create();
    $this->cliente = User::factory()->create();
});

it('cada droguería ve a su personal y a todos los clientes', function () {
    enDrogueria($this->norte);
    expect(User::pluck('id')->all())->toEqualCanonicalizing([$this->vendedorNorte->id, $this->cliente->id]);

    enDrogueria($this->sur);
    expect(User::pluck('id')->all())->toEqualCanonicalizing([$this->vendedorSur->id, $this->cliente->id]);
});

it('el personal de otra droguería no existe para esta, ni buscándolo por id ni por correo', function () {
    enDrogueria($this->norte);

    expect(User::find($this->vendedorSur->id))->toBeNull()
        ->and(User::where('email', $this->vendedorSur->email)->first())->toBeNull();
});

it('un cliente se encuentra desde cualquier droguería', function () {
    enDrogueria($this->sur);

    expect(User::find($this->cliente->id)?->is($this->cliente))->toBeTrue();
});

it('sin droguería actual no se consulta: falla cerrado en vez de mostrar a todos', function () {
    expect(fn () => User::count())->toThrow(SinDrogueriaActual::class);
});
