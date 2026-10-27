<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Droguería inicial
    |--------------------------------------------------------------------------
    |
    | Los datos con los que DrogueriaInicialSeeder crea el establecimiento la
    | primera vez. Salen del entorno, no del código: son datos reales del
    | negocio (como el NIT) y no se inventan. Nombre, razón social
    | y NIT son obligatorios; sin ellos el seeder se niega a correr.
    |
    | R11 exige mostrar en el sitio los datos del establecimiento y el enlace a
    | la Entidad Territorial de Salud: por eso están aquí también.
    |
    */

    'inicial' => [
        'nombre' => env('DROGUERIA_NOMBRE'),
        'razon_social' => env('DROGUERIA_RAZON_SOCIAL'),
        'nit' => env('DROGUERIA_NIT'),
        'direccion' => env('DROGUERIA_DIRECCION'),
        'telefono' => env('DROGUERIA_TELEFONO'),
        'whatsapp' => env('DROGUERIA_WHATSAPP'),
        'email' => env('DROGUERIA_EMAIL'),
        'ciudad' => env('DROGUERIA_CIUDAD', 'Florencia'),
        'departamento' => env('DROGUERIA_DEPARTAMENTO', 'Caquetá'),
        'url_verificacion_ets' => env('DROGUERIA_URL_ETS'),
    ],

];
