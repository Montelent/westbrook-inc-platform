<?php

namespace App\Services;

use App\Contracts\FinancialInsightProvider;
use InvalidArgumentException;

class FinancialInsightProviderRegistry
{
    /** @var array<string, FinancialInsightProvider> */
    private array $providers = [];

    public function register(FinancialInsightProvider $provider): void
    {
        $code = strtolower(trim($provider->code()));
        if (preg_match('/^[a-z0-9][a-z0-9._-]{1,63}$/', $code) !== 1) {
            throw new InvalidArgumentException('Financial insight provider code is invalid.');
        }
        if (isset($this->providers[$code])) {
            throw new InvalidArgumentException('Financial insight provider is already registered.');
        }

        $this->providers[$code] = $provider;
    }

    public function get(string $code): FinancialInsightProvider
    {
        return $this->providers[strtolower(trim($code))]
            ?? throw new InvalidArgumentException('Financial insight provider is not configured.');
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_keys($this->providers);
    }
}
