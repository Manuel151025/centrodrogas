<?php

/*
 * Mensajes de validación en español. Solo las reglas que el sistema usa: se
 * agregan cuando una pantalla necesita otra.
 */
return [
    'required' => 'Escribe :attribute.',
    'email' => ':Attribute no parece un correo válido.',
    'string' => ':Attribute tiene que ser un texto.',
    'confirmed' => 'Las dos :attribute no coinciden.',
    'numeric' => ':Attribute tiene que ser un número.',
    'integer' => ':Attribute tiene que ser un número entero.',
    'in' => 'El valor de :attribute no es válido.',
    'exists' => 'El valor de :attribute no es válido.',
    'boolean' => 'El valor de :attribute no es válido.',
    'date' => ':Attribute no es una fecha válida.',
    'decimal' => ':Attribute tiene que tener :decimal decimales.',
    'min' => [
        'numeric' => ':Attribute tiene que ser al menos :min.',
        'string' => ':Attribute tiene que tener al menos :min caracteres.',
    ],
    'max' => [
        'numeric' => ':Attribute no puede ser mayor que :max.',
        'string' => ':Attribute no puede tener más de :max caracteres.',
    ],
    'current_password' => 'La contraseña no es correcta.',

    'password' => [
        'letters' => 'La contraseña debe tener al menos una letra.',
        'mixed' => 'La contraseña debe tener mayúsculas y minúsculas.',
        'numbers' => 'La contraseña debe tener al menos un número.',
        'symbols' => 'La contraseña debe tener al menos un símbolo.',
        'uncompromised' => 'Esa contraseña apareció en una filtración de datos: elige otra.',
    ],

    'attributes' => [
        'email' => 'el correo',
        'password' => 'la contraseña',
        'password_confirmation' => 'la confirmación de la contraseña',
        'code' => 'el código',
        'recovery_code' => 'el código de recuperación',
        'precio' => 'el precio',
    ],
];
