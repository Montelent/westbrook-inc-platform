<?php

namespace Tests\Unit;

use App\Contracts\MarketDataProviderAdapter;
use App\Data\MarketDataQuote;
use App\Services\MarketDataProviderRegistry;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MarketDataProviderContractTest extends TestCase
{
    public function test_quote_maps_normalized_provider_data_to_observation_input(): void
    {
        $quote = new MarketDataQuote(
            providerReference: 'vendor-quote-123',
            quoteCurrencyCode: 'usd',
            lastPrice: '123.450000000000',
            bidPrice: '123.440000000000',
            askPrice: '123.460000000000',
            volume: '100.00000000',
            observedAt: CarbonImmutable::parse('2026-12-30T10:00:00Z'),
            payloadHash: hash('sha256', 'provider-payload'),
        );

        $input = $quote->toObservationInput('instrument-uuid', 'sample_feed');

        $this->assertSame('instrument-uuid', $input['instrument_uuid']);
        $this->assertSame('sample_feed', $input['provider_code']);
        $this->assertSame('USD', $input['quote_currency_code']);
        $this->assertSame('vendor-quote-123', $input['provider_reference']);
        $this->assertSame(hash('sha256', 'provider-payload'), $input['payload_hash']);
    }

    public function test_quote_rejects_missing_price_and_invalid_payload_digest(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new MarketDataQuote(
            providerReference: 'vendor-quote-123',
            quoteCurrencyCode: 'USD',
            lastPrice: null,
            bidPrice: null,
            askPrice: null,
            volume: null,
            observedAt: CarbonImmutable::now(),
            payloadHash: 'not-a-sha256-digest',
        );
    }

    public function test_registry_resolves_registered_adapter_and_rejects_duplicate_codes(): void
    {
        $registry = new MarketDataProviderRegistry;
        $adapter = new class implements MarketDataProviderAdapter
        {
            public function code(): string
            {
                return 'sample_feed';
            }

            public function fetchQuote(string $providerSymbol): MarketDataQuote
            {
                return new MarketDataQuote(
                    providerReference: 'sample-1',
                    quoteCurrencyCode: 'USD',
                    lastPrice: '1.25',
                    bidPrice: null,
                    askPrice: null,
                    volume: null,
                    observedAt: CarbonImmutable::now(),
                    payloadHash: hash('sha256', $providerSymbol),
                );
            }
        };

        $registry->register($adapter);
        $this->assertSame($adapter, $registry->get('SAMPLE_FEED'));
        $this->assertSame(['sample_feed'], $registry->registeredCodes());

        $this->expectException(InvalidArgumentException::class);
        $registry->register($adapter);
    }
}
