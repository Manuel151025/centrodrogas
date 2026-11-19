<?php

use App\Modules\Identidad\Http\Middleware\SinRecordarme;
use Laravel\Fortify\Features;

/*
 * Ingreso del personal con Laravel Fortify (ADR-13, doc 03).
 *
 * Solo lo que se usa: ingreso, recuperación de contraseña y verificación en
 * dos pasos. Sin registro: al personal lo da de alta un administrador
 * (RF01-08). Las vistas son nuestras (Identidad/Resources/views/acceso) y las
 * reglas propias (quién puede entrar, límite de intentos) están en
 * IdentidadServiceProvider.
 */
return [

    'guard' => 'web',

    'passwords' => 'users',

    'username' => 'email',

    'email' => 'email',

    'lowercase_usernames' => true,

    // Adónde va el personal al entrar.
    'home' => '/panel',

    'prefix' => '',

    'domain' => null,

    // Antes de Fortify corre el grupo web, y con él el middleware que fija la
    // droguería del sitio: el proveedor de usuarios ya la necesita para buscar.
    // Sin «recordarme», y con un tope general por persona o IP en todas las
    // rutas de acceso (recuperar la contraseña no tiene límite propio).
    'middleware' => ['web', SinRecordarme::class, 'throttle:acceso'],

    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
    ],

    'views' => true,

    'features' => [
        // Recuperar la contraseña manda un correo: mientras el correo vaya al log
        // (hasta configurar el SMTP, doc 11), no se ofrece. Si no, el usuario
        // esperaría un correo que no llega, y el enlace con su token quedaría en
        // los logs.
        ...(env('MAIL_MAILER', 'log') === 'log' ? [] : [Features::resetPasswords()]),
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]),
    ],

];
