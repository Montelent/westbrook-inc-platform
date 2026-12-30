<?php

namespace App\Contracts;

use App\Data\MarketDataQuote;
use App\Models\MarketInstrument;
use DateTimeImmutable;

interface MarketDataProviderAdapter
{
    /**
     * Return normalized quotes for one instrument.
     *
     * Implementations must enforce provider timeouts, TLS verification,
     * bounded response sizes and provider-specific rate limits.
     *
     * @return iterable<MarketDataQuote>
     */
    public function fetch(MarketInstrument $instrument, DateTimeImmutable $requestedAt): iterable;

    public function code(): string;
}
