<?php

return [
    'default_provider' => env('FINANCIAL_INSIGHT_PROVIDER'),
    'allow_external_ai' => (bool) env('FINANCIAL_INSIGHT_ALLOW_EXTERNAL_AI', false),
    'prompt_version' => env('FINANCIAL_INSIGHT_PROMPT_VERSION', 'portfolio-summary-v1'),
];
