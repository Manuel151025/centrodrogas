<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Clave de la huella del documento
    |--------------------------------------------------------------------------
    |
    | `numero_documento` se guarda cifrado; para buscar por documento sin
    | descifrar se guarda además su huella, un HMAC-SHA256 con esta clave.
    |
    | Es una clave propia y no APP_KEY: rotar APP_KEY no puede romper el
    | índice. Y es secreta porque un documento tiene pocos dígitos: sin clave,
    | la huella se revertiría probando todos los números posibles.
    |
    | Generarla una vez:  php -r "echo bin2hex(random_bytes(32));"
    | Cambiarla obliga a recalcular todas las huellas.
    |
    */

    'clave_huella_documento' => env('IDENTIDAD_CLAVE_HUELLA'),

];
