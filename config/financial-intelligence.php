<?php

return [
    'default_provider' => env('FINANCIAL_INSIGHT_PROVIDER'),
    'allow_external_ai' => filter_var(env('FINANCIAL_INSIGHT_ALLOW_EXTERNAL_AI', false), FILTER_VALIDATE_BOOL),
    'prompt_version' => env('FINANCIAL_INSIGHT_PROMPT_VERSION', 'portfolio-summary-v1'),
];
