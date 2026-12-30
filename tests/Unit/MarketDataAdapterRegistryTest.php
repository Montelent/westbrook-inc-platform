<?php

namespace Tests\Unit;

use App\Services\MarketDataAdapterRegistry;
use InvalidArgumentException;
use Tests\TestCase;

class MarketDataAdapterRegistryTest extends TestCase
{
    public function test_no_provider_is_enabled_by_default(): void
    {
        config(['market-data.adapters' => []]);

        $registry = app(MarketDataAdapterRegistry::class);

        $this->assertSame([], $registry->enabledCodes());
        $this->expectException(InvalidArgumentException::class);
        $registry->get('example-feed');
    }

    public function test_disabled_provider_cannot_be_resolved(): void
    {
        config(['market-data.adapters.example-feed' => [
            'enabled' => false,
            'class' => \stdClass::class,
        ]]);

        $this->expectException(InvalidArgumentException::class);
        app(MarketDataAdapterRegistry::class)->get('example-feed');
    }

    public function test_enabled_provider_with_invalid_contract_is_rejected(): void
    {
        config(['market-data.adapters.example-feed' => [
            'enabled' => true,
            'class' => \stdClass::class,
        ]]);

        $this->expectException(\LogicException::class);
        app(MarketDataAdapterRegistry::class)->get('example-feed');
    }
}
