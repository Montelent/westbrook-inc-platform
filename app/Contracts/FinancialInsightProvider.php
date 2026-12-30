<?php

namespace App\Contracts;

use App\Data\FinancialInsightPrompt;
use App\Data\FinancialInsightResult;

interface FinancialInsightProvider
{
    public function code(): string;

    public function generate(FinancialInsightPrompt $prompt): FinancialInsightResult;
}
