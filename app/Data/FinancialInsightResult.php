<?php

namespace App\Data;

final readonly class FinancialInsightResult
{
    public function __construct(
        public string $providerCode,
        public string $modelName,
        public string $content,
    ) {}
}
