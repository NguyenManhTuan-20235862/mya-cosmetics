<?php
// Separate demo seed; never invoked by the installation DatabaseSeeder.
return [
    'password' => env('DEMO_SEED_PASSWORD') ?: env('ADMIN_PASSWORD'),
];
