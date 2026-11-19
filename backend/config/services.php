<?php

return [
    'google' => [
        'password_setup' => env('GOOGLE_PASSWORD_SETUP', false),
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],
];
