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
