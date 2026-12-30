<?php

namespace App\Data;

final readonly class FinancialInsightPrompt
{
    public function __construct(
        public string $instruction,
        public array $context,
        public string $promptVersion,
    ) {}
}
