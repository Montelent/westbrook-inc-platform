<?php

namespace App\Services;

use App\Contracts\MarketDataProviderAdapter;
use InvalidArgumentException;
use LogicException;

class MarketDataAdapterRegistry
{
    /**
     * Resolve only explicitly enabled adapters from server-side configuration.
     */
    public function get(string $code): MarketDataProviderAdapter
    {
        $definition = config('market-data.adapters.'.$code);

        if (! is_array($definition) || ($definition['enabled'] ?? false) !== true) {
            throw new InvalidArgumentException('Market-data provider is not enabled.');
        }

        $class = $definition['class'] ?? null;
        if (! is_string($class) || ! class_exists($class)) {
            throw new LogicException('The configured market-data adapter class is unavailable.');
        }

        $adapter = app($class);
        if (! $adapter instanceof MarketDataProviderAdapter || $adapter->code() !== $code) {
            throw new LogicException('The configured adapter does not satisfy the provider contract.');
        }

        return $adapter;
    }

    /**
     * @return list<string>
     */
    public function enabledCodes(): array
    {
        $adapters = config('market-data.adapters', []);

        if (! is_array($adapters)) {
            return [];
        }

        $codes = [];
        foreach ($adapters as $code => $definition) {
            if (is_string($code) && is_array($definition) && ($definition['enabled'] ?? false) === true) {
                $codes[] = $code;
            }
        }

        sort($codes);

        return $codes;
    }
}
