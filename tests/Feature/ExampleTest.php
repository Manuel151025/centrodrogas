<?php

use App\Support\Tenancy\Drogueria;

/*
 * La página de inicio responde cuando el sitio tiene su droguería: el grupo
 * web la establece en cada petición y, sin ella, falla cerrado (ADR-13).
 */

it('la aplicación responde con la droguería del sitio establecida', function () {
    Drogueria::factory()->create(['activa' => true]);

    $this->get('/')->assertOk();
});
