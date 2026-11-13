<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Maestro de medicamentos del INVIMA
    |--------------------------------------------------------------------------
    |
    | «Código Único de Medicamentos Vigentes», datos abiertos del INVIMA en
    | datos.gov.co (conjunto i7cb-raxc, actualización mensual). Lo descarga
    | `php artisan catalogo:importar-maestro` (HU-03.1).
    |
    */

    'invima' => [
        'url_cum_vigentes' => env('INVIMA_URL_CUM_VIGENTES', 'https://www.datos.gov.co/api/views/i7cb-raxc/rows.csv?accessType=DOWNLOAD'),
    ],

];
