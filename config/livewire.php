<?php

/*
 * Solo lo que cambia respecto a la configuración de Livewire: el resto lo
 * pone el paquete (mergeConfigFrom).
 */
return [

    // La paginación con las clases de Bootstrap, que el sistema de diseño (doc 10) reescribe.
    'pagination_theme' => 'bootstrap',

    // Las subidas temporales (HU-05.1): en el disco privado, como mucho 5 MB
    // (el límite de las listas) y no más de 10 por minuto por persona.
    'temporary_file_upload' => [
        'disk' => 'local',
        'rules' => ['required', 'file', 'max:5120'],
        'directory' => 'livewire-tmp',
        'middleware' => 'throttle:10,1',
        'preview_mimes' => [],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],

];
