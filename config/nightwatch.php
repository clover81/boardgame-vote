<?php

// El resto de opciones vienen de la configuración del paquete laravel/nightwatch.
// Solo se activa cuando el entorno tiene token: en local y en tests no envía nada.
return [
    'enabled' => env('NIGHTWATCH_ENABLED', filled(env('NIGHTWATCH_TOKEN'))),
];
