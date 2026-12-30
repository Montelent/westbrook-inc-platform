<?php

namespace App\Services;

use App\Contracts\MarketDataProviderAdapter;
use InvalidArgumentException;

final class MarketDataProviderRegistry
{
    /** @var array<string, MarketDataProviderAdapter> */
    private array $adapters = [];

    public function register(MarketDataProviderAdapter $adapter): void
    {
        $code = strtolower(trim($adapter->code()));

        if (! preg_match('/^[a-z0-9][a-z0-9_-]{1,59}$/', $code)) {
            throw new InvalidArgumentException('Provider adapter code must be a stable 2–60 character identifier.');
        }

        if (isset($this->adapters[$code])) {
            throw new InvalidArgumentException("A market-data adapter is already registered for [{$code}].");
        }

        $this->adapters[$code] = $adapter;
    }

    public function get(string $code): MarketDataProviderAdapter
    {
        $normalized = strtolower(trim($code));

        return $this->adapters[$normalized]
            ?? throw new InvalidArgumentException("No market-data adapter is registered for [{$normalized}].");
    }

    /** @return list<string> */
    public function registeredCodes(): array
    {
        return array_keys($this->adapters);
    }
}
