<?php

namespace App\Contracts;

use App\Data\MarketDataQuote;

interface MarketDataProviderAdapter
{
    public function code(): string;

    /**
     * Fetch a single normalized quote for the provider's configured symbol.
     *
     * Adapters must not persist data or decide internal quality status.
     */
    public function fetchQuote(string $providerSymbol): MarketDataQuote;
}
