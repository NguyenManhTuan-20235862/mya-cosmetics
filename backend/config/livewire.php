<?php

return [
    // Browser uploads go through Laravel. A direct S3 temporary upload would
    // expose MinIO's Docker-only hostname in a presigned URL.
    'temporary_file_upload' => [
        'disk' => 'local',
        'directory' => 'livewire-tmp',
        'rules' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,avif,csv,txt', 'max:5120'],
        'middleware' => 'throttle:60,1',
        'cleanup' => true,
    ],
];
