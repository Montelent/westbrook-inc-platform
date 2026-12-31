<?php

return [
    'default' => env('FILESYSTEM_DISK', 'local'),
    'evidence_disk' => env('EVIDENCE_STORAGE_DISK', 'evidence_private'),
    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],
        'evidence_private' => [
            'driver' => 'local',
            'root' => storage_path('app/private/evidence'),
            'serve' => false,
            'throw' => true,
            'report' => true,
        ],
        'evidence_s3' => [
            'driver' => 's3',
            'key' => env('EVIDENCE_AWS_ACCESS_KEY_ID'),
            'secret' => env('EVIDENCE_AWS_SECRET_ACCESS_KEY'),
            'region' => env('EVIDENCE_AWS_DEFAULT_REGION', 'us-east-1'),
            'bucket' => env('EVIDENCE_AWS_BUCKET'),
            'endpoint' => env('EVIDENCE_AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('EVIDENCE_AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => 'private',
            'throw' => true,
            'report' => true,
        ],
        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],
    ],
    'links' => [public_path('storage') => storage_path('app/public')],
];
