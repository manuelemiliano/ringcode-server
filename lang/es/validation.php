<?php
return [
    'required' => 'El campo :attribute es obligatorio.',
    'confirmed' => 'La confirmación del campo :attribute no coincide.',
    'min' => [
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'password' => [
        'letters' => 'El campo :attribute debe contener al menos una letra.',
        'mixed' => 'El campo :attribute debe contener al menos una letra mayúscula y una minúscula.',
        'numbers' => 'El campo :attribute debe contener al menos un número.',
        'symbols' => 'El campo :attribute debe contener al menos un símbolo.',
        'uncompromised' => 'El texto ingresado en :attribute se ha filtrado en una brecha de datos. Por favor elija un :attribute diferente.',
    ],
    'attributes' => [
        'password' => 'contraseña',
        'email' => 'correo electrónico',
    ],
];