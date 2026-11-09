<?php

$endpoint = env('AWS_ENDPOINT');
$localMinio = env('APP_ENV') === 'local' && parse_url((string) $endpoint, PHP_URL_HOST) === 'minio';

return ['default' => env('FILESYSTEM_DISK', 's3'), 'disks' => ['local' => ['driver' => 'local', 'root' => storage_path('app/private'), 'throw' => true], 's3' => ['driver' => 's3', 'key' => env('AWS_ACCESS_KEY_ID'), 'secret' => env('AWS_SECRET_ACCESS_KEY'), 'region' => env('AWS_DEFAULT_REGION', 'us-east-1'), 'bucket' => env('AWS_BUCKET', 'mya'), 'url' => env('AWS_URL'), 'endpoint' => env('AWS_ENDPOINT'), 'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', true), 'throw' => true],
    'private_exports' => ['driver'=>'s3','key'=>env('AWS_EXPORT_ACCESS_KEY_ID',env('AWS_ACCESS_KEY_ID')),'secret'=>env('AWS_EXPORT_SECRET_ACCESS_KEY',env('AWS_SECRET_ACCESS_KEY')),'region'=>env('AWS_DEFAULT_REGION','us-east-1'),'bucket'=>env('AWS_EXPORT_BUCKET','mya-exports'),'endpoint'=>env('AWS_ENDPOINT'),'use_path_style_endpoint'=>env('AWS_USE_PATH_STYLE_ENDPOINT',true),'visibility'=>'private','throw'=>true],
    'private_reviews' => [
        'driver' => 's3',
        'key' => env('AWS_REVIEW_ACCESS_KEY_ID', $localMinio ? env('AWS_ACCESS_KEY_ID') : null),
        'secret' => env('AWS_REVIEW_SECRET_ACCESS_KEY', $localMinio ? env('AWS_SECRET_ACCESS_KEY') : null),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
        'bucket' => env('AWS_REVIEW_BUCKET', $localMinio ? 'mya-reviews' : null),
        'endpoint' => $endpoint,
        'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', true),
        'visibility' => 'private',
        'throw' => true,
    ],
]];
