<?php

return [
    'compliance_due_soon_days' => (int) env('INVESTOR_COMPLIANCE_DUE_SOON_DAYS', 30),
    'evidence_scanner' => [
        'endpoint' => env('EVIDENCE_SCANNER_ENDPOINT'),
        'token' => env('EVIDENCE_SCANNER_TOKEN'),
        'provider' => env('EVIDENCE_SCANNER_PROVIDER', 'external-http'),
        'timeout' => (int) env('EVIDENCE_SCANNER_TIMEOUT', 20),
    ],
];
