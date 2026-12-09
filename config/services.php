<?php

return [

    // Notificaciones en el móvil (Web Push). Las claves se generan una vez
    // con `php artisan push:vapid-keys`.
    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', env('APP_URL', 'http://localhost')),
    ],

    'bgg' => [
        'token' => env('BGG_API_TOKEN'),
        'collection_username' => env('BGG_COLLECTION_USERNAME'),
        'base_url' => 'https://boardgamegeek.com/xmlapi2',
    ],

    'game_descriptions' => [
        'enabled' => env('GAME_DESCRIPTIONS_AI_ENABLED', false),

        'auto_refill' => env('GAME_DESCRIPTIONS_AUTO_REFILL', false),

        'api_key' => env('OPENAI_API_KEY'),

        'model' => env(
            'OPENAI_DESCRIPTION_MODEL',
            'gpt-6-luna'
        ),
    ],

];
