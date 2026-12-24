<?php
return [
 'default' => env('DB_CONNECTION', 'pgsql'),
 'connections' => ['pgsql' => ['driver' => 'pgsql', 'host' => env('DB_HOST', 'postgres'), 'port' => env('DB_PORT', 5432), 'database' => env('DB_DATABASE'), 'username' => env('DB_USERNAME'), 'password' => env('DB_PASSWORD'), 'charset' => 'utf8', 'prefix' => '', 'prefix_indexes' => true, 'search_path' => 'public', 'sslmode' => env('DB_SSLMODE', 'prefer')]],
 'migrations' => ['table' => 'migrations', 'update_date_on_publish' => true],
 'redis' => ['client' => 'phpredis', 'options' => ['prefix' => env('REDIS_PREFIX', 'mya_')], 'default' => ['host' => env('REDIS_HOST', 'redis'), 'username'=>env('REDIS_USERNAME'), 'password' => env('REDIS_PASSWORD'), 'port' => (int) env('REDIS_PORT', 6379), 'database' => 0], 'cache' => ['host' => env('REDIS_HOST', 'redis'), 'username'=>env('REDIS_USERNAME'), 'password' => env('REDIS_PASSWORD'), 'port' => (int) env('REDIS_PORT', 6379), 'database' => 1]],
];
